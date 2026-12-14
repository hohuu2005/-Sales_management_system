# CLAUDE.md — Ngữ cảnh Dự án SIMS (Nhóm 15)

## 1. Tổng quan Hệ thống
- **Tên dự án:** SIMS (Sales and Inventory Management System — Hệ thống Quản lý Bán hàng & Tồn kho).
- **Nhóm thực hiện:** Nhóm 15 (Hồ Chí Hữu - NV001, Nguyễn Ngọc Sơn - TK002, Đào Văn Minh - BH003).
- **Kiến trúc bắt buộc:** Monolithic MVC thuần túy bằng **Laravel (PHP 8.2+)** + **Blade Templates** + **Session Auth** + **MySQL (`sims_db`)**.
- **Quy tắc kiến trúc:** KHÔNG chuyển sang SPA (React/Vue/Angular) hay API tách rời. Giữ nguyên mô hình MVC truyền thống kết hợp tầng Service (`app/Services`) và Middleware phân quyền RBAC (`app/Http/Middleware/CheckRole.php`).
- **Tài liệu gốc trong repo:** Thư mục `docs/` chứa báo cáo phân tích UML (Use Case, 21 Sequence Diagram, Class Diagram, ERD) và file prototype `sims-complete-design-v2.html`.

## 2. Cơ sở dữ liệu (8 Bảng — Khớp 100% ERD Chương 5)
Không tự ý thêm bảng mới ngoài 8 bảng sau:
1. `users`: `id`, `employee_code` (UNIQUE), `username` (UNIQUE), `password_hash`, `full_name`, `email`, `phone`, `role` (`ADMIN`, `STOCKKEEPER`, `SALES`), `work_shift`, `is_active`, `created_at`, `updated_at`.
2. `categories`: `id`, `name`, `slug` (UNIQUE), `description`, `created_by` (FK -> `users.id`), `created_at`, `updated_at`.
3. `products`: `id`, `sku_code` (UNIQUE), `category_id` (FK -> `categories.id`, `ON DELETE RESTRICT`), `name`, `unit`, `cost_price`, `selling_price`, `image_url`, `attributes_json` (JSON, cast `array`), `is_active`, `created_at`, `updated_at`.
4. `inventories`: `id`, `product_id` (UNIQUE FK -> `products.id`, `ON DELETE CASCADE`), `current_stock`, `safety_stock` (mặc định 10), `shelf_location`, `updated_at` (KHÔNG có `created_at` -> Model đặt `public $timestamps = false;`).
5. `orders`: `id`, `order_code` (UNIQUE), `user_id` (FK -> `users.id`), `total_amount`, `payment_method` (`CASH` | `VIETQR`), `customer_paid`, `change_amount`, `created_at` (`const UPDATED_AT = null;`).
6. `order_details`: `id`, `order_id` (FK -> `orders.id`), `product_id` (FK -> `products.id`), `quantity`, `unit_price`, `subtotal` (`public $timestamps = false;`).
7. `stock_imports`: `id`, `import_code` (UNIQUE), `user_id` (FK -> `users.id`), `supplier_name`, `total_cost`, `note`, `created_at` (`const UPDATED_AT = null;`).
8. `stock_import_details`: `id`, `stock_import_id` (FK -> `stock_imports.id`), `product_id` (FK -> `products.id`), `quantity`, `import_price`, `subtotal` (`public $timestamps = false;`).

## 3. Phân quyền RBAC (`CheckRole` Middleware)
Sau khi đăng nhập tại `POST /login`, hệ thống tự động điều hướng theo `Auth::user()->role`:
- **`ADMIN`** -> `/products`: Toàn quyền Danh mục (`/categories`), Hàng hóa (`/products`), Nhân sự & Phân quyền (`/users`), Báo cáo Doanh thu & Tồn kho (`/reports/revenue`, `/reports/inventory`).
- **`STOCKKEEPER`** -> `/stock-imports/create`: Lập phiếu nhập kho (`/stock-imports/create`, `POST /stock-imports`), Lịch sử nhập kho (`/stock-imports`), Cảnh báo tồn kho (`/reports/inventory`).
- **`SALES`** -> `/pos`: Quầy bán hàng POS (`/pos`, `GET /pos/scan`, `POST /pos/checkout`), Lịch sử đơn trong ca (`/pos/history`).
- **Xử lý vượt quyền:** Mọi request sai vai trò phải bị chặn bởi `CheckRole` và trả về **HTTP 403 Forbidden**.

## 4. Ràng buộc Nghiệp vụ Cốt lõi
1. **Chống xuất âm kho:** `PosCheckoutService::processCheckout()` phải chạy trong `DB::transaction()` kèm `lockForUpdate()` trên bảng `inventories` và kiểm tra `Inventory::hasEnoughStock($qty)`.
2. **Đồng bộ Thanh toán:**
   - `CASH`: `customer_paid >= total_amount`, `change_amount = customer_paid - total_amount`.
   - `VIETQR`: `customer_paid == total_amount`, `change_amount = 0`.
3. **Snapshot giá:** Lưu cứng `products.selling_price` vào `order_details.unit_price` lúc bán để việc đổi giá sau này không làm sai lệch hóa đơn cũ.
4. **Toàn vẹn dữ liệu & Xóa mềm:**
   - Cấm xóa danh mục đang có sản phẩm (`ON DELETE RESTRICT`).
   - Cấm xóa cứng sản phẩm hoặc nhân viên đã có giao dịch; chỉ cập nhật `is_active = 0`.
   - Cấm `ADMIN` tự khóa hoặc tự hạ quyền tài khoản của chính mình.
5. **Cảnh báo tồn kho:** Lọc các sản phẩm thỏa mãn `current_stock <= safety_stock`.

## 5. Quy tắc Chỉnh sửa & Kiểm thử
- **Sửa giao diện cục bộ:** Sửa từng layer/component trực tiếp trên Figma, sau đó chỉ cập nhật đúng file Blade tương ứng trong `resources/views/` thay vì viết lại toàn bộ trang.
- **Lệnh hay dùng:**
  - Nạp lại CSDL & dữ liệu mẫu: `php artisan migrate:fresh --seed`
  - Chạy kiểm thử tự động: `php artisan test`
  - Chạy server cục bộ: `php artisan serve`
