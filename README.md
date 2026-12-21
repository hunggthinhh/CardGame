# CardGame Laravel - Docker Compose

Website game bài giải trí được nâng cấp lên **PHP Laravel 13**, sử dụng **PHP 8.4**, **Apache**, **MySQL 8** và **phpMyAdmin**.

## 1. Cấu trúc kiến trúc Laravel
- `app/Models/`: `User`, `GameRoom`, `RoomPlayer`, `GameState`, `CoinTransaction`, `GameHistory`.
- `app/Services/`:
  - `FixedAdminService`: đồng bộ tài khoản quản trị cố định từ `.env`.
  - `TienLenEngine` / `TienLenRoomService`: luật và trạng thái Tiến lên miền Nam.
  - `CaoToEngine` / `CaoToRoomService`: luật Liêng 3 lá, lượt cược, side-pot và thanh toán.
- `app/Http/Controllers/`: `AuthController`, `LobbyController`, `AdminDashboardController`, `TienLenController`, `CaoToController`.
- `app/Http/Middleware/`: `EnsureUserIsActive`, `EnsureUserIsAdmin`.
- `resources/views/`: giao diện Blade (`auth/login`, `lobby`, `admin/dashboard`, `games/tien_len/index`, `games/cao_to/index`).
- `tests/`: kiểm thử tự động PHPUnit cho luật chơi, xác thực, quản trị và phòng.

## Luật Liêng 3 lá
- Bàn chơi hỗ trợ 2–6 người; admin chọn tiền sàn và quy tắc chất khi hòa lúc tạo phòng.
- Mỗi ván chia 3 lá, sau đó có một vòng cược với theo, tố, úp bỏ và tất tay.
- Xếp hạng: Sáp > Liêng (A-2-3 đến Q-K-A, không có K-A-2) > Ảnh > điểm.
- Khi cược tất tay lệch mức, tiền được giải quyết qua các pot theo mức đóng góp; người đã úp không được nhận pot.
- Dashboard tổng quan quản trị tại `/admin/overview` thống kê Top 10 người nạp xu và hoa hồng 5% mỗi ván trên pot sau khi hoàn tiền cược không có đối thủ; có thể lọc theo ngày, tuần hoặc tháng. Ván trước khi triển khai không có dữ liệu hoa hồng để thống kê.
- Lịch sử nạp/rút trong trang quản trị có thể xuất thành tệp Excel `.xlsx`; tệp được tạo từ dữ liệu mới nhất và hỗ trợ các bộ lọc người chơi, người thực hiện và ngày.
- Người chơi gửi yêu cầu nạp xu tại sảnh; quản trị viên duyệt trong `/admin/deposit-requests`, trang tính Google được cập nhật và quản trị viên nhận tin nhắn Zalo OA khi tích hợp được cấu hình.

## 2. Khởi chạy với Docker Compose
```bash
docker compose up -d --build
```

- Website: `http://localhost:8082` (hoặc cổng `APP_PORT` trong `.env`)
- phpMyAdmin: `http://localhost:8081` in this setup (or the configured `PMA_PORT`).

## 3. Tài khoản quản trị mặc định
Cấu hình trong `.env`:
- `ADMIN_USERNAME=admin`
- `ADMIN_PASSWORD=Admin@CardGame2026!`

Đăng nhập tại `/login`.

## 4. Kiểm thử tự động
Image chạy ứng dụng không cài thư viện phát triển; cài PHPUnit trước khi chạy test:
```bash
docker compose exec app composer install --no-interaction --prefer-dist
docker compose exec -e APP_ENV=testing -e DB_CONNECTION=sqlite -e DB_DATABASE=:memory: app php artisan test
```

Sau khi cập nhật code, build lại image và chạy migration trên database hiện tại:
```bash
docker compose up -d --build
docker compose exec app php artisan migrate --force
```

# CardGame
