# MiniShop API

Backend Laravel + MySQL para o frontend Angular `Mini_Ecommerce`.

## Configuração

1. Criar a base MySQL:

```bash
mysql -u root -p -e "CREATE DATABASE IF NOT EXISTS mini_ecommerce CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
```

2. Ajustar `.env`:

```env
APP_URL=http://localhost:8000
FRONTEND_URL=http://localhost:4201
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=mini_ecommerce
DB_USERNAME=root
DB_PASSWORD=sua_password
```

3. Migrar e popular:

```bash
php artisan migrate --seed
php artisan serve
```

## Autenticação

Token Bearer customizado:

```http
Authorization: Bearer <token>
```

Credenciais seed:

- Admin: `admin@minishop.com` / `password`
- Cliente: `cliente@minishop.com` / `password`

## Endpoints principais

- `POST /api/v1/auth/register`
- `POST /api/v1/auth/login`
- `GET /api/v1/auth/me`
- `POST /api/v1/auth/logout`
- `GET /api/v1/categories`
- `GET /api/v1/products`
- `GET /api/v1/products/{product}`
- `GET /api/v1/cart`
- `POST /api/v1/cart/items`
- `DELETE /api/v1/cart/items/{itemId}`
- `GET /api/v1/wishlist`
- `POST /api/v1/wishlist/toggle`
- `GET /api/v1/orders`
- `GET /api/v1/orders/{order}`
- `PATCH /api/v1/orders/{order}/status`
- `POST /api/v1/reviews`
- `POST /api/v1/analytics/events`
- `GET /api/v1/admin/dashboard`
- `POST /api/v1/admin/products`
- `PATCH /api/v1/admin/products/{product}`
- `DELETE /api/v1/admin/products/{product}`
- `GET /api/v1/admin/coupons`
- `POST /api/v1/admin/coupons`

## Observação de ambiente

Se o Composer ou Artisan falhar com `DOMDocument`, instalar a extensão XML do PHP:

```bash
sudo apt install php8.3-xml
```
