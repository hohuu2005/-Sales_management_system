# SIMS — Hệ thống Quản lý Bán hàng và Tồn kho
![CI Status](https://github.com/hohuu2005/-Sales_management_system/actions/workflows/ci.yml/badge.svg)

Đồ án chuyên đề của **Nhóm 15** xây dựng theo kiến trúc **Monolithic MVC thuần túy** trên nền tảng **Laravel (PHP) & MySQL**, tham khảo bố cục thực tế từ KiotViet (tách biệt Back-office quản trị/kho và quầy bán hàng POS).

## 1. Thành viên Nhóm & Tài khoản Demo (Mật khẩu chung: `12345678`)

| Mã NV | Họ và Tên | Tên đăng nhập | Vai trò (RBAC) | Phân hệ chính |
| :--- | :--- | :--- | :--- | :--- |
| `NV001` | Hồ Chí Hữu | `admin` | `ADMIN` | Hàng hóa, Danh mục, Nhân sự, Báo cáo |
| `TK002` | Nguyễn Ngọc Sơn | `thukho` | `STOCKKEEPER` | Lập phiếu nhập kho, Lịch sử nhập, Cảnh báo tồn |
| `BH003` | Đào Văn Minh | `banhang` | `SALES` | Quầy bán hàng POS, Quét SKU, Lịch sử ca |

## 2. Công nghệ & Quy trình Kỹ thuật Áp dụng
- **Kiến trúc:** Laravel Monolithic MVC + Blade Templates + Session Auth + MySQL (8 bảng chuẩn hóa khóa ngoại).
- **Phân quyền (RBAC):** Custom Middleware `CheckRole` kiểm soát quyền truy cập 3 vai trò (`ADMIN`, `STOCKKEEPER`, `SALES`), trả về `403 Forbidden` khi truy cập trái phép.
- **Quy trình AI Coding & Thiết kế:** Tập trung tài liệu phân tích tại `docs/` và tệp ngữ cảnh `CLAUDE.md` để công cụ AI Coding làm việc trực tiếp trên thư mục dự án, kết hợp chỉnh sửa trực tiếp từng layer trên Figma.
- **Kiểm thử & CI/CD:** Unit Test & Feature Test (PHPUnit) tích hợp chạy tự động trên GitHub Actions (`.github/workflows/ci.yml`).

## 3. Hướng dẫn Cài đặt & Chạy Dự án (Local)

```bash
# 1. Clone dự án
git clone https://github.com/hohuu2005/-Sales_management_system.git
cd sims-project

# 2. Cài đặt thư viện
composer install

# 3. Cấu hình môi trường (.env kết nối MySQL sims_db)
cp .env.example .env
php artisan key:generate

# 4. Tạo 8 bảng CSDL và nạp dữ liệu mẫu
php artisan migrate:fresh --seed

# 5. Chạy kiểm thử tự động (Unit Test & RBAC Test)
php artisan test

# 6. Chạy web cục bộ tại http://127.0.0.1:8000
php artisan serve
```

<<<<<<< HEAD
3. Mở trình duyệt: http://localhost:8000

Lưu ý: `migrate:fresh --seed` xóa toàn bộ dữ liệu cũ và tạo lại dữ liệu mẫu.

## Tài khoản mẫu (mật khẩu đều là `12345678`)

| Tên đăng nhập | Vai trò | Màn hình sau khi đăng nhập |
|---|---|---|
| `admin` | ADMIN | Hàng hóa và danh mục |
| `thukho` | STOCKKEEPER | Lập phiếu nhập kho |
| `banhang` | SALES | Bán hàng POS |

## Chức năng theo vai trò

| Vai trò | Chức năng |
|---|---|
| Mọi vai trò | Đăng nhập, đăng xuất, đổi mật khẩu |
| ADMIN | Quản lý danh mục, quản lý hàng hóa (thêm, sửa, ngừng bán), quản lý người dùng (thêm, sửa, phân quyền, khóa), báo cáo doanh thu, báo cáo tồn kho |
| STOCKKEEPER | Lập phiếu nhập kho, lịch sử phiếu nhập, cảnh báo tồn kho |
| SALES | Bán hàng POS (quét mã, giỏ hàng, thanh toán tiền mặt hoặc chuyển khoản), lịch sử giao dịch, tra cứu sản phẩm |

## Phần chưa làm

- Mã QR chuyển khoản mới là hình minh họa, chưa sinh mã VietQR thật.
- Chưa có tải ảnh sản phẩm (cột `image_url` để trống).
- Chưa có kiểm thử tự động.

## Tài liệu

Bộ tài liệu kỹ thuật bằng tiếng Việt dành cho người phát triển và kiểm thử nằm trong [docs/](docs/00-muc-luc.md). Bắt đầu bằng [mục lục tài liệu](docs/00-muc-luc.md), đặc biệt đọc [luồng bán hàng POS](docs/02-luong-ban-hang-pos.md) để hiểu từ tìm và quét mã đến tạo hóa đơn, lọc lịch sử và xem/in lại hóa đơn. Khi triển khai MySQL bằng XAMPP, xem [hướng dẫn chạy MySQL](docs/09-huong-dan-chay-mysql.md).

## Cấu trúc thư mục chính

```
app/Http/Controllers/   Nhận request, kiểm tra dữ liệu, trả View hoặc JSON
app/Http/Middleware/    CheckRole: phân quyền theo vai trò
app/Services/           Nghiệp vụ nhiều bước, có transaction (bán hàng, nhập kho, tạo sản phẩm)
app/Models/             8 model tương ứng 8 bảng
database/migrations/    Định nghĩa các bảng
database/seeders/       Dữ liệu mẫu
resources/views/        Giao diện Blade
routes/web.php          Toàn bộ đường dẫn
docs/GIAI_THICH_CODE.md Giải thích từng file và từng luồng xử lý
=======
## 4. Cấu trúc Thư mục Chính
```text
sims-project/
├── .github/workflows/ci.yml    # Pipeline CI/CD tự động chạy test trên GitHub Actions
├── app/
│   ├── Http/Controllers/       # 7 Controllers xử lý 21 Routes MVC
│   ├── Http/Middleware/        # CheckRole.php (Phân quyền RBAC)
│   ├── Models/                 # 8 Eloquent Models khớp ERD
│   └── Services/               # PosCheckoutService, StockImportService, ReportService
├── database/
│   ├── migrations/             # 8 bảng CSDL chuẩn hóa khóa ngoại
│   └── seeders/                # DatabaseSeeder.php (3 tài khoản, 2 danh mục, 3 sản phẩm)
├── docs/                       # Báo cáo phân tích UML & Prototype 14 màn hình
├── tests/
│   ├── Unit/                   # Unit Test tồn kho, tính tiền thừa
│   └── Feature/                # Feature Test phân quyền RBAC (200 / 403)
├── CLAUDE.md                   # Ngữ cảnh dự án cho AI Coding Tools
└── README.md                   # Tài liệu giới thiệu dự án
>>>>>>> feature/stock-import
```
