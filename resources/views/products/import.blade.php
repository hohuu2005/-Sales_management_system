@extends('layouts.app')

@section('title', 'Import hàng hóa')

@section('content')
    <div class="card">
        <div class="row-between">
            <h3>Import dữ liệu hàng hóa</h3>
            <a class="btn btn-outline" href="{{ url('/products') }}">Quay lại danh sách</a>
        </div>

        <p class="muted mt">
            Hỗ trợ .xlsx, .xls, .csv; tối đa 5 MB và 500 dòng dữ liệu. Giữ nguyên tiêu đề cột trong mẫu;
            danh mục phải tồn tại. Sản phẩm mới có tồn kho 0. Trong CSV, ô chứa nhiều URL ảnh cần đặt trong dấu ngoặc kép.
        </p>

        <div class="form-actions">
            <a class="btn btn-outline" href="{{ url('/products/import/template/xlsx') }}">Tải mẫu Excel</a>
            <a class="btn btn-outline" href="{{ url('/products/import/template/csv') }}">Tải mẫu CSV</a>
        </div>

        <form method="POST" action="{{ url('/products/import/preview') }}" enctype="multipart/form-data" class="mt">
            @csrf
            <label for="file">Chọn file hàng hóa *</label>
            <input class="input" id="file" name="file" type="file" accept=".xlsx,.xls,.csv" required>
            <button type="submit" class="btn btn-blue mt">Tải lên và xem trước</button>
        </form>
    </div>

    @isset($preview)
        <div class="card mt">
            <h3>Kết quả kiểm tra file</h3>
            <p class="mt">
                Dòng hợp lệ: <b>{{ $preview['valid_count'] }}</b>;
                dòng lỗi sẽ bỏ qua: <b>{{ $preview['error_count'] }}</b>.
            </p>

            @if ($preview['rows'] !== [])
                <table>
                    <thead>
                        <tr>
                            <th>Dòng</th>
                            <th>Mã SKU</th>
                            <th>Tên sản phẩm</th>
                            <th>Danh mục</th>
                            <th>Thông tin thêm</th>
                            <th>Kết quả</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($preview['rows'] as $row)
                            <tr>
                                <td>{{ $row['row_number'] }}</td>
                                <td>{{ $row['sku_code'] }}</td>
                                <td>{{ $row['name'] }}</td>
                                <td>{{ $row['category_name'] }}</td>
                                <td>
                                    <details>
                                        <summary>Xem thông tin</summary>
                                        <ul class="import-details">
                                            @foreach ($row['details'] as $label => $value)
                                                @if ($value !== '')
                                                    <li><b>{{ $label }}:</b> {{ $value }}</li>
                                                @endif
                                            @endforeach
                                        </ul>
                                    </details>
                                </td>
                                <td>
                                    @if ($row['errors'] === [])
                                        <span class="badge badge-green">Hợp lệ</span>
                                    @else
                                        <span class="badge badge-red">Lỗi</span>
                                        <ul class="import-errors">
                                            @foreach ($row['errors'] as $error)
                                                <li>{{ $error }}</li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @else
                <p class="muted mt">File không có dòng dữ liệu để import.</p>
            @endif

            @if ($token)
                <form method="POST" action="{{ url('/products/import/confirm') }}" class="form-actions">
                    @csrf
                    <input type="hidden" name="token" value="{{ $token }}">
                    <button type="submit" class="btn btn-green">
                        Xác nhận import {{ $preview['valid_count'] }} dòng hợp lệ
                    </button>
                </form>
            @endif
        </div>
    @endisset
@endsection
