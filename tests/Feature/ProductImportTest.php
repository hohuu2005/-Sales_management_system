<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class ProductImportTest extends TestCase
{
    use RefreshDatabase;

    private function createAdminAndCategory(): array
    {
        $admin = User::create([
            'employee_code' => 'NV-IMPORT',
            'username' => 'admin-import',
            'password_hash' => Hash::make('12345678'),
            'full_name' => 'Admin Import',
            'email' => 'admin-import@sims.vn',
            'phone' => null,
            'role' => 'ADMIN',
            'work_shift' => 'Ca test',
            'is_active' => true,
        ]);

        $category = Category::create([
            'name' => 'Danh mục Import',
            'slug' => 'danh-muc-import',
            'description' => null,
            'created_by' => $admin->id,
        ]);

        return [$admin, $category];
    }

    private function headers(): array
    {
        return [
            'ma_sku',
            'ten_san_pham',
            'danh_muc',
            'don_vi_tinh',
            'gia_von',
            'gia_ban_le',
            'ton_toi_thieu',
            'vi_tri_ke',
            'kich_co',
            'mau_sac',
            'han_su_dung',
            'hinh_anh',
        ];
    }

    private function validRow(array $overrides = []): array
    {
        return array_replace([
            'SKU-NEW',
            'Sản phẩm mới',
            'dANH MỤC iMPORT',
            'Cái',
            '1,234',
            '2.500',
            '1,000',
            'A1',
            'M',
            'Đỏ',
            now()->addDays(30)->format('Y-m-d'),
            'https://example.com/one.jpg, https://example.com/two.jpg',
        ], $overrides);
    }

    private function csvUpload(array $rows, string $filename = 'products.csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($filename, $this->csvContents($rows));
    }

    private function csvContents(array $rows): string
    {
        $stream = fopen('php://temp', 'r+');
        fputcsv($stream, $this->headers(), ',', '"', '\\');
        foreach ($rows as $row) {
            fputcsv($stream, $row, ',', '"', '\\');
        }
        rewind($stream);
        $contents = stream_get_contents($stream);
        fclose($stream);

        return "\xEF\xBB\xBF".$contents;
    }

    private function spreadsheetUpload(string $format): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray($this->headers(), null, 'A1');
        $spreadsheet->getActiveSheet()->fromArray($this->validRow(), null, 'A2');
        $spreadsheet->getActiveSheet()->setCellValue('K2', Date::PHPToExcel(now()->addDays(30)));
        $spreadsheet->getActiveSheet()->getStyle('K2')->getNumberFormat()->setFormatCode('yyyy-mm-dd');

        $path = tempnam(sys_get_temp_dir(), 'sims-import-');
        $writer = $format === 'xls' ? new Xls($spreadsheet) : new Xlsx($spreadsheet);
        $writer->save($path);
        $contents = file_get_contents($path);
        unlink($path);
        $spreadsheet->disconnectWorksheets();

        return UploadedFile::fake()->createWithContent("products.{$format}", $contents);
    }

    private function spreadsheetUploadRows(string $format, array $rows): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray($this->headers(), null, 'A1');
        $spreadsheet->getActiveSheet()->fromArray($rows, null, 'A2');
        $spreadsheet->getActiveSheet()
            ->getStyle('K2:K'.(count($rows) + 1))
            ->getNumberFormat()
            ->setFormatCode('@');
        foreach ($rows as $index => $row) {
            if (is_string($row[10] ?? null) && trim($row[10]) !== '') {
                $richText = new RichText;
                $richText->createTextRun($row[10]);
                $spreadsheet->getActiveSheet()->setCellValue('K'.($index + 2), $richText);
            }
        }

        $path = tempnam(sys_get_temp_dir(), 'sims-import-');
        $writer = $format === 'xls' ? new Xls($spreadsheet) : new Xlsx($spreadsheet);
        $writer->save($path);
        $contents = file_get_contents($path);
        unlink($path);
        $spreadsheet->disconnectWorksheets();

        return UploadedFile::fake()->createWithContent("products.{$format}", $contents);
    }

    public function test_preview_and_confirm_import_only_valid_rows_with_normalized_values(): void
    {
        [$admin, $category] = $this->createAdminAndCategory();
        $existing = Product::create([
            'sku_code' => 'EXIST-001',
            'name' => 'Sản phẩm đã có',
            'category_id' => $category->id,
            'unit' => 'Cái',
            'cost_price' => 1000,
            'selling_price' => 2000,
            'is_active' => true,
        ]);

        $this->assertNotNull($existing->id);

        $response = $this->actingAs($admin)->from('/products/import')->post('/products/import/preview', [
            'file' => $this->csvUpload([
                $this->validRow(),
                $this->validRow([
                    0 => 'exist-001',
                    1 => 'SKU trùng hoa thường',
                    2 => 'Danh mục Import',
                ]),
                $this->validRow([
                    0 => 'SKU-BAD-CATEGORY',
                    2 => 'Danh mục không tồn tại',
                ]),
            ]),
        ]);

        $response->assertOk()->assertViewHas('preview');
        $preview = $response->viewData('preview');
        $this->assertSame(1, $preview['valid_count']);
        $this->assertSame(2, $preview['error_count']);
        $this->assertStringContainsString('không phân biệt hoa/thường', implode(' ', $preview['rows'][1]['errors']));

        $this->actingAs($admin)->post('/products/import/confirm', [
            'token' => $response->viewData('token'),
        ])->assertRedirect('/products')
            ->assertSessionHas('success', 'Import thành công 1 dòng; bỏ qua 2 dòng lỗi.');

        $product = Product::where('sku_code', 'SKU-NEW')->firstOrFail();
        $this->assertSame('1234.00', $product->cost_price);
        $this->assertSame('2500.00', $product->selling_price);
        $this->assertSame([
            'size' => 'M',
            'color' => 'Đỏ',
            'exp_date' => now()->addDays(30)->format('Y-m-d'),
        ], $product->attributes_json);
        $this->assertSame([
            'https://example.com/one.jpg',
            'https://example.com/two.jpg',
        ], $product->images_json);
        $this->assertDatabaseHas('inventories', [
            'product_id' => $product->id,
            'current_stock' => 0,
            'safety_stock' => 1000,
        ]);
    }

    public function test_import_preview_supports_xlsx_and_xls_files(): void
    {
        [$admin] = $this->createAdminAndCategory();

        foreach (['xlsx', 'xls'] as $format) {
            $response = $this->actingAs($admin)->post('/products/import/preview', [
                'file' => $this->spreadsheetUpload($format),
            ]);

            $response->assertOk()->assertViewHas('preview');
            $this->assertSame(1, $response->viewData('preview')['valid_count']);
        }
    }

    public function test_excel_rich_text_dates_and_later_case_insensitive_sku_duplicates_give_expected_25_row_counts(): void
    {
        [$admin] = $this->createAdminAndCategory();
        Category::create([
            'name' => 'Thời trang',
            'slug' => 'thoi-trang-import',
            'description' => null,
            'created_by' => $admin->id,
        ]);
        Category::create([
            'name' => 'Đồ uống',
            'slug' => 'do-uong-import',
            'description' => null,
            'created_by' => $admin->id,
        ]);

        $rows = [];
        for ($number = 101; $number <= 115; $number++) {
            $category = $number <= 105 || in_array($number, [111, 112, 114], true)
                ? 'Thời trang'
                : 'Đồ uống';
            $expiryDates = [
                106 => '2027-08-15',
                107 => '2027-06-30',
                108 => '2027-09-20',
                109 => '2027-05-10',
                110 => '2027-04-05',
                113 => '2027-11-01',
                115 => '2027-07-18',
            ];
            $row = $this->validRow([
                0 => "SKU{$number}",
                1 => "Sản phẩm {$number}",
                2 => $category,
                10 => $expiryDates[$number] ?? '',
            ]);
            $rows[] = $row;
        }

        array_push(
            $rows,
            $this->validRow([0 => 'SKU116', 1 => '']),
            $this->validRow([0 => 'SKU101', 1 => 'SKU trùng lần sau']),
            $this->validRow([0 => 'sku102', 1 => 'SKU trùng lần sau']),
            $this->validRow([
                0 => 'SKU119',
                1 => 'Bánh quy',
                2 => 'Thực phẩm',
                10 => '2027-10-01',
            ]),
            $this->validRow([0 => 'SKU120', 2 => 'Thời trang', 3 => '']),
            $this->validRow([0 => 'SKU121', 2 => 'Đồ uống', 4 => -5000, 10 => '2027-06-01']),
            $this->validRow([0 => 'SKU122', 2 => 'Đồ uống', 5 => 0, 10 => '2027-06-01']),
            $this->validRow([0 => 'SKU123', 2 => 'Đồ uống', 6 => 2.5, 10 => '2027-08-01']),
            $this->validRow([0 => 'SKU124', 2 => 'Đồ uống', 10 => '2025-01-10']),
            $this->validRow([0 => 'SKU125', 2 => 'Thời trang', 11 => 'khong-phai-url, ftp://example.com/anh.jpg']),
        );

        $this->assertCount(25, $rows);

        foreach (['xlsx', 'xls'] as $format) {
            $response = $this->actingAs($admin)->post('/products/import/preview', [
                'file' => $this->spreadsheetUploadRows($format, $rows),
            ]);

            $response->assertOk();
            $preview = $response->viewData('preview');
            $this->assertSame(15, $preview['valid_count'], $format);
            $this->assertSame(10, $preview['error_count'], $format);
            $this->assertSame('SKU101', $preview['rows'][0]['sku_code'], $format);
            $this->assertSame([], $preview['rows'][0]['errors'], $format);
            $this->assertContains('Mã SKU bị trùng trong file (không phân biệt hoa/thường).', $preview['rows'][16]['errors'], $format);
            $this->assertContains('Mã SKU bị trùng trong file (không phân biệt hoa/thường).', $preview['rows'][17]['errors'], $format);
            $this->assertNotContains('Hạn sử dụng phải có định dạng YYYY-MM-DD hoặc DD/MM/YYYY.', $preview['rows'][5]['errors'], $format);

            $expectedErrors = [
                15 => 'Tên sản phẩm là bắt buộc.',
                16 => 'Mã SKU bị trùng trong file',
                17 => 'Mã SKU bị trùng trong file',
                18 => 'không tồn tại.',
                19 => 'Đơn vị tính là bắt buộc.',
                20 => 'Giá vốn phải là số',
                21 => 'Giá bán lẻ phải là số',
                22 => 'Tồn tối thiểu phải là số nguyên',
                23 => 'Hạn sử dụng phải là ngày trong tương lai.',
                24 => 'URL ảnh phải là địa chỉ HTTP hoặc HTTPS hợp lệ.',
            ];
            foreach ($expectedErrors as $rowIndex => $expectedError) {
                $this->assertCount(1, $preview['rows'][$rowIndex]['errors'], $format);
                $this->assertStringContainsString($expectedError, $preview['rows'][$rowIndex]['errors'][0], $format);
            }
        }
    }

    public function test_preview_rejects_case_insensitive_skus_duplicated_in_the_file(): void
    {
        [$admin] = $this->createAdminAndCategory();

        $response = $this->actingAs($admin)->post('/products/import/preview', [
            'file' => $this->csvUpload([
                $this->validRow([0 => 'SKU-DUP']),
                $this->validRow([0 => 'sku-dup']),
            ]),
        ]);

        $response->assertOk();
        $preview = $response->viewData('preview');
        $this->assertSame(1, $preview['valid_count']);
        $this->assertSame(1, $preview['error_count']);
        $this->assertSame([], $preview['rows'][0]['errors']);
        $this->assertStringContainsString('bị trùng', implode(' ', $preview['rows'][1]['errors']));
    }

    public function test_confirm_rolls_back_the_batch_if_a_product_write_fails(): void
    {
        [$admin] = $this->createAdminAndCategory();
        $previewResponse = $this->actingAs($admin)->post('/products/import/preview', [
            'file' => $this->csvUpload([
                $this->validRow([0 => 'SKU-ROLLBACK-1']),
                $this->validRow([0 => 'SKU-ROLLBACK-2']),
            ]),
        ]);
        $previewResponse->assertOk();
        $this->assertSame(2, $previewResponse->viewData('preview')['valid_count']);

        DB::statement(
            "CREATE TRIGGER fail_second_inventory BEFORE INSERT ON inventories
             WHEN NEW.product_id = 2
             BEGIN SELECT RAISE(ABORT, 'forced import failure'); END;",
        );

        $this->actingAs($admin)->post('/products/import/confirm', [
            'token' => $previewResponse->viewData('token'),
        ])->assertRedirect('/products/import')->assertSessionHasErrors('import');

        $this->assertDatabaseCount('products', 0);
        $this->assertDatabaseCount('inventories', 0);
    }

    public function test_csv_with_semicolon_delimiter_is_supported(): void
    {
        [$admin] = $this->createAdminAndCategory();
        $stream = fopen('php://temp', 'r+');
        fputcsv($stream, $this->headers(), ';', '"', '\\');
        fputcsv($stream, $this->validRow(), ';', '"', '\\');
        rewind($stream);
        $contents = "\xEF\xBB\xBF".stream_get_contents($stream);
        fclose($stream);

        $response = $this->actingAs($admin)->post('/products/import/preview', [
            'file' => UploadedFile::fake()->createWithContent('products.csv', $contents),
        ]);

        $response->assertOk();
        $this->assertSame(1, $response->viewData('preview')['valid_count']);
    }

    public function test_csv_preview_normalizes_supported_expiry_date_formats_and_distinguishes_invalid_or_past_dates(): void
    {
        [$admin] = $this->createAdminAndCategory();
        $serialDate = (string) Date::PHPToExcel(now()->addDays(32));

        $response = $this->actingAs($admin)->post('/products/import/preview', [
            'file' => $this->csvUpload([
                $this->validRow([0 => 'SKU-ISO-DATE', 10 => now()->addDays(30)->format('Y-m-d')]),
                $this->validRow([0 => 'SKU-DMY-DATE', 10 => now()->addDays(31)->format('d/m/Y')]),
                $this->validRow([0 => 'SKU-SLASH-DATE', 10 => now()->addDays(33)->format('Y/m/d')]),
                $this->validRow([0 => 'SKU-DASH-DATE', 10 => now()->addDays(34)->format('d-m-Y')]),
                $this->validRow([0 => 'SKU-SERIAL-DATE', 10 => $serialDate]),
                $this->validRow([0 => 'SKU-INVALID-DATE', 10 => '2027-02-30']),
                $this->validRow([0 => 'SKU-PAST-DATE', 10 => '2025-01-10']),
            ]),
        ]);

        $response->assertOk();
        $preview = $response->viewData('preview');
        $this->assertSame(5, $preview['valid_count']);
        $this->assertSame(2, $preview['error_count']);
        $this->assertStringContainsString('định dạng ngày hợp lệ', implode(' ', $preview['rows'][5]['errors']));
        $this->assertSame('Hạn sử dụng phải là ngày trong tương lai.', $preview['rows'][6]['errors'][0]);
    }

    public function test_preview_rejects_more_than_five_image_urls(): void
    {
        [$admin] = $this->createAdminAndCategory();
        $images = implode(', ', array_map(
            static fn (int $number): string => "https://example.com/{$number}.jpg",
            range(1, 6),
        ));

        $response = $this->actingAs($admin)->post('/products/import/preview', [
            'file' => $this->csvUpload([$this->validRow([11 => $images])]),
        ]);

        $response->assertOk();
        $this->assertSame(0, $response->viewData('preview')['valid_count']);
        $this->assertStringContainsString(
            'tối đa 5 URL ảnh',
            implode(' ', $response->viewData('preview')['rows'][0]['errors']),
        );
    }

    public function test_preview_rejects_invalid_prices_stock_and_expiry_date(): void
    {
        [$admin] = $this->createAdminAndCategory();

        $response = $this->actingAs($admin)->post('/products/import/preview', [
            'file' => $this->csvUpload([
                $this->validRow([
                    0 => 'SKU-INVALID-VALUES',
                    4 => '-1',
                    5 => '0',
                    6 => '1.5',
                    10 => now()->subDay()->format('Y-m-d'),
                ]),
            ]),
        ]);

        $response->assertOk();
        $this->assertSame(0, $response->viewData('preview')['valid_count']);
        $errors = implode(' ', $response->viewData('preview')['rows'][0]['errors']);
        $this->assertStringContainsString('Giá vốn', $errors);
        $this->assertStringContainsString('Giá bán lẻ', $errors);
        $this->assertStringContainsString('Tồn tối thiểu', $errors);
        $this->assertStringContainsString('Hạn sử dụng', $errors);
    }

    public function test_preview_rejects_files_over_row_limit_and_file_size_limit(): void
    {
        [$admin] = $this->createAdminAndCategory();
        $rows = [];
        for ($number = 1; $number <= 500; $number++) {
            $rows[] = $this->validRow([0 => "SKU-{$number}"]);
        }

        $atRowLimit = $this->actingAs($admin)->post('/products/import/preview', [
            'file' => $this->csvUpload($rows),
        ]);
        $atRowLimit->assertOk();
        $this->assertSame(500, $atRowLimit->viewData('preview')['valid_count']);

        $rows[] = $this->validRow([0 => 'SKU-501']);
        $this->actingAs($admin)
            ->from('/products/import')
            ->post('/products/import/preview', ['file' => $this->csvUpload($rows)])
            ->assertRedirect('/products/import')
            ->assertSessionHasErrors('file');

        $content = rtrim($this->csvContents([$this->validRow()]), "\r\n");
        $targetSize = 5 * 1024 * 1024;
        $content .= ','.str_repeat('x', $targetSize - strlen($content) - 3)."\r\n";
        $this->assertSame($targetSize, strlen($content));

        $this->actingAs($admin)
            ->post('/products/import/preview', [
                'file' => UploadedFile::fake()->createWithContent('at-limit.csv', $content),
            ])
            ->assertOk();

        $this->actingAs($admin)
            ->from('/products/import')
            ->post('/products/import/preview', [
                'file' => UploadedFile::fake()->create('oversized.csv', 5121, 'text/csv'),
            ])
            ->assertRedirect('/products/import')
            ->assertSessionHasErrors('file');
    }

    public function test_template_downloads_are_available_for_csv_and_xlsx(): void
    {
        [$admin] = $this->createAdminAndCategory();

        $this->actingAs($admin)->get('/products/import/template/csv')
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');

        $this->actingAs($admin)->get('/products/import/template/xlsx')
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    public function test_non_admin_cannot_open_product_import(): void
    {
        $user = User::create([
            'employee_code' => 'NV-IMPORT-SALES',
            'username' => 'sales-import',
            'password_hash' => Hash::make('12345678'),
            'full_name' => 'Sales Import',
            'email' => 'sales-import@sims.vn',
            'phone' => null,
            'role' => 'SALES',
            'work_shift' => 'Ca test',
            'is_active' => true,
        ]);

        $this->actingAs($user)->get('/products/import')->assertForbidden();
    }
}
