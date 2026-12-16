# CardGame Laravel - Docker Compose

Website game bài giải trí được nâng cấp lên **PHP Laravel 13**, sử dụng **PHP 8.4**, **Apache**, **MySQL 8** và **phpMyAdmin**.

## 1. Cấu trúc kiến trúc Laravel
- `app/Models/`: `User`, `GameRoom`, `RoomPlayer`, `GameState`, `CoinTransaction`, `GameHistory`.
- `app/Services/`:
  - `FixedAdminService`: đồng bộ tài khoản quản trị cố định từ `.env`.
  - `TienLenEngine`: bộ luật Tiến lên miền Nam (chia bài, phân loại tổ hợp, so sánh chặt bài, lượt đánh).
  - `TienLenRoomService`: quản lý vào/rời phòng, trạng thái ván chơi, lưu lịch sử thắng thua vào `game_history`.
- `app/Http/Controllers/`: `AuthController`, `LobbyController`, `AdminDashboardController`, `TienLenController`.
- `app/Http/Middleware/`: `EnsureUserIsActive`, `EnsureUserIsAdmin`.
- `resources/views/`: giao diện Blade (`auth/login`, `lobby`, `admin/dashboard`, `games/tien_len/index`).
- `tests/`: kiểm thử tự động PHPUnit cho luật chơi, xác thực, quản trị và phòng Tiến lên.

## 2. Khởi chạy với Docker Compose
```bash
docker compose up -d --build
```

- Website: `http://localhost:8082` (hoặc cổng `APP_PORT` trong `.env`)
- phpMyAdmin: `http://localhost:8081`

## 3. Tài khoản quản trị mặc định
Cấu hình trong `.env`:
- `ADMIN_USERNAME=admin`
- `ADMIN_PASSWORD=Admin@CardGame2026!`

Đăng nhập tại `/login`.

## 4. Kiểm thử tự động
```bash
php artisan test
```
# CardGame
