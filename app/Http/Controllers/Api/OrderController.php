<?php

namespace App\Http\Controllers\Api;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Commerce\InventoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
    public function __construct(private readonly InventoryService $inventory) {}

    public function index(Request $request): JsonResponse
    {
        $orders = Order::with(['items', 'payment'])
            ->when(! $this->isStaff($request), fn ($query) => $query->where('user_id', $request->user()->id))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')->toString()))
            ->when($request->filled('payment_status'), fn ($query) => $query->whereHas('payment', fn ($payment) => $payment->where('status', $request->string('payment_status')->toString())))
            ->when($request->filled('customer_id') && $this->isStaff($request), fn ($query) => $query->where('user_id', $request->integer('customer_id')))
            ->when($request->filled('date_from'), fn ($query) => $query->whereDate('created_at', '>=', $request->date('date_from')))
            ->when($request->filled('date_to'), fn ($query) => $query->whereDate('created_at', '<=', $request->date('date_to')))
            ->when($request->filled('search') && $this->isStaff($request), function ($query) use ($request) {
                $search = $request->string('search')->toString();
                $query->where(function ($inner) use ($search) {
                    $inner->where('order_number', 'like', "%{$search}%")
                        ->orWhereHas('user', fn ($user) => $user->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"));
                });
            })
            ->latest()
            ->paginate(min($request->integer('per_page', 10), 100));

        return response()->json($orders);
    }

    public function show(Request $request, Order $order): JsonResponse
    {
        $this->authorizeOrderAccess($request, $order);

        return response()->json($order->load(['items.product.primaryImage', 'payment', 'statusHistories.changedBy']));
    }

    public function updateStatus(Request $request, Order $order): JsonResponse
    {
        $this->requireStaff($request);

        $data = $request->validate([
            'status' => ['required', 'string', Rule::in(array_column(OrderStatus::cases(), 'value'))],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $from = $order->status;
        $updates = ['status' => $data['status']];

        if ($data['status'] === OrderStatus::Paid->value) {
            $updates['paid_at'] = now();
        } elseif ($data['status'] === OrderStatus::Shipped->value) {
            $updates['shipped_at'] = now();
        } elseif ($data['status'] === OrderStatus::Delivered->value) {
            $updates['delivered_at'] = now();
        }

        $order->update($updates);

        $order->statusHistories()->create([
            'changed_by' => $request->user()?->id,
            'from_status' => $from instanceof OrderStatus ? $from->value : $from,
            'to_status' => $data['status'],
            'note' => $request->input('note'),
        ]);

        return response()->json($order->refresh()->load('statusHistories'));
    }

    public function cancel(Request $request, Order $order): JsonResponse
    {
        $this->authorizeOrderAccess($request, $order);

        $data = $request->validate(['note' => ['nullable', 'string', 'max:1000']]);

        $cancelled = DB::transaction(function () use ($request, $order, $data) {
            $order = Order::with('items.product', 'items.variant', 'payment')->lockForUpdate()->findOrFail($order->id);
            $status = $this->statusValue($order);

            if (in_array($status, [OrderStatus::Shipped->value, OrderStatus::Delivered->value, OrderStatus::Cancelled->value, OrderStatus::Refunded->value], true)) {
                throw ValidationException::withMessages(['order' => ['Esta encomenda já não pode ser cancelada.']]);
            }

            foreach ($order->items as $item) {
                if ($item->product) {
                    $this->inventory->increment($item->product, $item->variant, $item->quantity);
                }
            }

            $order->payment?->update(['status' => PaymentStatus::Cancelled->value]);
            $order->update(['status' => OrderStatus::Cancelled->value]);
            $order->statusHistories()->create([
                'changed_by' => $request->user()?->id,
                'from_status' => $status,
                'to_status' => OrderStatus::Cancelled->value,
                'note' => $data['note'] ?? 'Encomenda cancelada.',
            ]);

            return $order->refresh()->load(['items.product.primaryImage', 'payment', 'statusHistories']);
        });

        return response()->json($cancelled);
    }

    public function refund(Request $request, Order $order): JsonResponse
    {
        $this->requireStaff($request);

        $data = $request->validate([
            'note' => ['nullable', 'string', 'max:1000'],
            'restock' => ['sometimes', 'boolean'],
        ]);

        $refunded = DB::transaction(function () use ($request, $order, $data) {
            $order = Order::with('items.product', 'items.variant', 'payment')->lockForUpdate()->findOrFail($order->id);
            $status = $this->statusValue($order);

            if (in_array($status, [OrderStatus::Cancelled->value, OrderStatus::Refunded->value], true)) {
                throw ValidationException::withMessages(['order' => ['Esta encomenda não pode ser reembolsada.']]);
            }

            if ($data['restock'] ?? false) {
                foreach ($order->items as $item) {
                    if ($item->product) {
                        $this->inventory->increment($item->product, $item->variant, $item->quantity);
                    }
                }
            }

            $order->payment?->update([
                'status' => PaymentStatus::Refunded->value,
                'payload' => array_filter([
                    'refund_note' => $data['note'] ?? null,
                    'refunded_at' => now()->toIso8601String(),
                ]),
            ]);
            $order->update(['status' => OrderStatus::Refunded->value]);
            $order->statusHistories()->create([
                'changed_by' => $request->user()?->id,
                'from_status' => $status,
                'to_status' => OrderStatus::Refunded->value,
                'note' => $data['note'] ?? 'Encomenda reembolsada.',
            ]);

            return $order->refresh()->load(['items.product.primaryImage', 'payment', 'statusHistories']);
        });

        return response()->json($refunded);
    }

    private function authorizeOrderAccess(Request $request, Order $order): void
    {
        if ($this->isStaff($request) || $order->user_id === $request->user()?->id) {
            return;
        }

        abort(response()->json(['message' => 'Forbidden.'], 403));
    }

    private function requireStaff(Request $request): void
    {
        if (! $this->isStaff($request)) {
            abort(response()->json(['message' => 'Forbidden.'], 403));
        }
    }

    private function isStaff(Request $request): bool
    {
        $role = $request->user()?->role;
        $roleValue = $role instanceof UserRole ? $role->value : $role;

        return in_array($roleValue, [UserRole::Admin->value, UserRole::Manager->value], true);
    }

    private function statusValue(Order $order): string
    {
        return $order->status instanceof OrderStatus ? $order->status->value : $order->status;
    }
}
