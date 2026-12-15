import pandas as pd
import openpyxl

columns = [
    "ma_sku", "ten_san_pham", "danh_muc", "don_vi_tinh",
    "gia_von", "gia_ban_le", "ton_toi_thieu", "vi_tri_ke",
    "kich_co", "mau_sac", "han_su_dung", "hinh_anh"
]

rows = [
    # 1..15: Dòng hợp lệ
    ["SKU101", "Áo thun cổ tròn basic", "Thời trang", "Cái", 85000, 149000, 10, "Kệ A1 - Tầng 1", "L", "Trắng", "", "https://images.unsplash.com/photo-1521572163474-6864f9cf17ab?w=600"],
    ["SKU102", "Quần kaki nam dáng đứng", "Thời trang", "Cái", 180000, 295000, 8, "Kệ A1 - Tầng 2", "32", "Be", "", "https://images.unsplash.com/photo-1542272604-787c3835535d?w=600, https://images.unsplash.com/photo-1473966968600-fa801b869a1a?w=600"],
    ["SKU103", "Áo khoác gió chống nắng", "Thời trang", "Cái", 210000, 350000, 6, "Kệ A2 - Tầng 1", "XL", "Xanh navy", "", "https://images.unsplash.com/photo-1551028719-00167b16eac5?w=600"],
    ["SKU104", "Áo sơ mi oxford dài tay", "Thời trang", "Cái", 155000, 265000, 12, "Kệ A2 - Tầng 2", "M", "Xanh nhạt", "", ""],
    ["SKU105", "Váy midi xếp ly nữ", "Thời trang", "Cái", 165000, 289000, 7, "Kệ A3 - Tầng 1", "S", "Đen", "", "https://images.unsplash.com/photo-1595777457583-95e059d581b8?w=600"],
    ["SKU106", "Nước suối tinh khiết 500ml", "Đồ uống", "Chai", 3200, 6000, 30, "Kệ B1 - Tầng 1", "", "", "2027-08-15", "https://images.unsplash.com/photo-1548839140-29a749e1cf4d?w=600"],
    ["SKU107", "Trà ô long đóng chai 450ml", "Đồ uống", "Chai", 6500, 11000, 20, "Kệ B1 - Tầng 2", "", "", "2027-06-30", "https://images.unsplash.com/photo-1556679343-c7306c1976bc?w=600"],
    ["SKU108", "Cà phê sữa lon 185ml", "Đồ uống", "Lon", 9000, 15000, 24, "Kệ B2 - Tầng 1", "", "", "2027-09-20", "https://images.unsplash.com/photo-1517701604599-bb29b565090c?w=600, https://images.unsplash.com/photo-1461023058943-07fcbe16d735?w=600"],
    ["SKU109", "Nước ép cam nguyên chất 1L", "Đồ uống", "Hộp", 22000, 36000, 15, "Kệ B2 - Tầng 2", "", "", "2027-05-10", ""],
    ["SKU110", "Sữa chua uống hương dâu lốc 4", "Đồ uống", "Lốc", 19500, 32000, 10, "Kệ B3 - Tầng 1", "", "", "2027-04-05", "https://images.unsplash.com/photo-1563636619-e9143da7973b?w=600"],
    ["SKU111", "Áo polo thể thao thoáng khí", "Thời trang", "Cái", 110000, 189000, 15, "Kệ A1 - Tầng 3", "L", "Xám", "", "https://images.unsplash.com/photo-1586790170083-2f9ceadc732d?w=600"],
    ["SKU112", "Quần short nỉ năng động", "Thời trang", "Cái", 95000, 165000, 10, "Kệ A3 - Tầng 2", "M", "Ghi đậm", "", ""],
    ["SKU113", "Nước tăng lực lon 250ml", "Đồ uống", "Lon", 8500, 14000, 25, "Kệ B1 - Tầng 3", "", "", "2027-11-01", "https://images.unsplash.com/photo-1622483767028-3f66f32aef97?w=600"],
    ["SKU114", "Mũ lưỡi trai canvas trơn", "Thời trang", "Cái", 55000, 99000, 12, "Kệ A4 - Tầng 1", "Free size", "Đen", "", "https://images.unsplash.com/photo-1588850561407-ed78c282e89b?w=600"],
    ["SKU115", "Trà đào cam sả chai 500ml", "Đồ uống", "Chai", 7500, 13000, 18, "Kệ B3 - Tầng 2", "", "", "2027-07-18", "https://images.unsplash.com/photo-1544145945-f90425340c7e?w=600"],

    # 16..25: Dòng lỗi đa dạng để test validate
    ["SKU116", "", "Thời trang", "Cái", 70000, 120000, 5, "Kệ A1 - Tầng 1", "M", "Trắng", "", "https://images.unsplash.com/photo-1521572163474-6864f9cf17ab?w=600"],
    ["SKU101", "Áo thun cổ tròn trùng mã", "Thời trang", "Cái", 80000, 139000, 5, "Kệ A1 - Tầng 1", "M", "Trắng", "", ""],
    ["sku102", "Quần kaki trùng SKU chữ thường", "Thời trang", "Cái", 170000, 279000, 4, "Kệ A1 - Tầng 2", "30", "Be", "", ""],
    ["SKU119", "Bánh quy bơ hộp thiếc", "Thực phẩm", "Hộp", 45000, 75000, 10, "Kệ C1 - Tầng 1", "", "", "2027-10-01", ""],
    ["SKU120", "Áo hoodie nỉ bông", "Thời trang", "", 190000, 320000, 6, "Kệ A2 - Tầng 1", "L", "Nâu", "", ""],
    ["SKU121", "Nước chanh muối chai 500ml", "Đồ uống", "Chai", -5000, 10000, 10, "Kệ B1 - Tầng 1", "", "", "2027-06-01", ""],
    ["SKU122", "Sữa hạt óc chó hộp 180ml", "Đồ uống", "Hộp", 12000, 0, 12, "Kệ B2 - Tầng 1", "", "", "2027-06-01", ""],
    ["SKU123", "Nước yến sào hũ 70ml", "Đồ uống", "Hũ", 25000, 42000, 2.5, "Kệ B3 - Tầng 1", "", "", "2027-08-01", ""],
    ["SKU124", "Sữa tươi thanh trùng 1L", "Đồ uống", "Hộp", 28000, 45000, 10, "Kệ B2 - Tầng 2", "", "", "2025-01-10", ""],
    ["SKU125", "Áo khoác denim xanh", "Thời trang", "Cái", 230000, 380000, 5, "Kệ A2 - Tầng 2", "L", "Xanh", "", "khong-phai-url, ftp://example.com/anh.jpg"]
]

df = pd.DataFrame(rows, columns=columns)
xlsx_path = "MauTestImport25SanPham.xlsx"
csv_path = "MauTestImport25SanPham.csv"

with pd.ExcelWriter(xlsx_path, engine="openpyxl") as writer:
    df.to_excel(writer, sheet_name="SanPhamImport", index=False)

wb = openpyxl.load_workbook(xlsx_path)
ws = wb["SanPhamImport"]
ws.freeze_panes = "A2"

for col_idx in range(1, len(columns) + 1):
    col_letter = openpyxl.utils.get_column_letter(col_idx)
    max_len = max(len(str(ws.cell(r, col_idx).value or "")) for r in range(1, ws.max_row + 1))
    ws.column_dimensions[col_letter].width = min(max(max_len + 4, 14), 42)

text_cols = [1, 2, 3, 4, 8, 9, 10, 11, 12]
for r in range(2, ws.max_row + 1):
    for c in text_cols:
        cell = ws.cell(r, c)
        if cell.value is not None and str(cell.value) != "":
            cell.number_format = "@"

wb.save(xlsx_path)
df.to_csv(csv_path, index=False, encoding="utf-8-sig")
print("Done:", xlsx_path, csv_path)