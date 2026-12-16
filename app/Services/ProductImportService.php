<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Product;
use App\Support\ProductImageUrlList;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Exception;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Csv;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Csv as CsvWriter;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Stringable;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductImportService
{
    public const MAX_ROWS = 500;

    private const HEADERS = [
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

    private const REQUIRED_HEADERS = [
        'ma_sku',
        'ten_san_pham',
        'danh_muc',
        'don_vi_tinh',
        'gia_von',
        'gia_ban_le',
        'ton_toi_thieu',
    ];

    public function __construct(private readonly ProductService $products) {}

    /**
     * @return array{rows: array<int, array<string, mixed>>, valid_rows: array<int, array<string, mixed>>, valid_count: int, error_count: int}
     */
    public function preview(UploadedFile $file): array
    {
        $data = $this->readFile($file);
        $missingHeaders = array_values(array_diff(self::REQUIRED_HEADERS, array_keys($data['headers'])));

        if ($missingHeaders !== []) {
            throw ValidationException::withMessages([
                'file' => 'File thiếu cột bắt buộc: '.implode(', ', $missingHeaders).'.',
            ]);
        }

        $categoryMap = $this->categoryMap();
        $preparedRows = [];

        foreach ($data['rows'] as $sourceRow) {
            if ($sourceRow['formula_fields'] === [] && $this->isBlankRow($sourceRow['values'])) {
                continue;
            }

            $preparedRows[] = $this->validateRow($sourceRow, $categoryMap);
        }

        if (count($preparedRows) > self::MAX_ROWS) {
            throw ValidationException::withMessages([
                'file' => 'File chỉ được có tối đa 500 dòng dữ liệu (không tính dòng tiêu đề).',
            ]);
        }

        $skuKeys = array_values(array_filter(
            array_column($preparedRows, 'sku_key'),
            static fn (string $skuKey): bool => $skuKey !== '',
        ));
        $existingSkus = $this->existingSkuKeys(array_unique($skuKeys));
        $rows = [];
        $validRows = [];
        $seenSkuKeys = [];

        foreach ($preparedRows as $row) {
            if ($row['sku_key'] !== '') {
                if (isset($seenSkuKeys[$row['sku_key']])) {
                    $row['errors'][] = 'Mã SKU bị trùng trong file (không phân biệt hoa/thường).';
                } else {
                    $seenSkuKeys[$row['sku_key']] = true;
                }
            }

            if ($row['sku_key'] !== '' && isset($existingSkus[$row['sku_key']])) {
                $row['errors'][] = 'Mã SKU đã tồn tại trên hệ thống (không phân biệt hoa/thường).';
            }

            $row['errors'] = array_values(array_unique($row['errors']));
            $row['valid'] = $row['errors'] === [];
            $row['display']['errors'] = $row['errors'];
            $row['display']['valid'] = $row['valid'];
            $rows[] = $row['display'];

            if ($row['valid']) {
                $validRows[] = $row['data'];
            }
        }

        return [
            'rows' => $rows,
            'valid_rows' => $validRows,
            'valid_count' => count($validRows),
            'error_count' => count($rows) - count($validRows),
        ];
    }

    public function rememberPreview(int $userId, array $preview): ?string
    {
        if ($preview['valid_rows'] === []) {
            return null;
        }

        $token = Str::random(48);

        Cache::put($this->cacheKey($token), [
            'user_id' => $userId,
            'rows' => $preview['valid_rows'],
            'valid_count' => $preview['valid_count'],
            'error_count' => $preview['error_count'],
        ], now()->addMinutes(30));

        return $token;
    }

    /**
     * @return array{imported: int, skipped: int}
     */
    public function confirm(string $token, int $userId): array
    {
        $preview = Cache::get($this->cacheKey($token));

        if (! is_array($preview) || ($preview['user_id'] ?? null) !== $userId) {
            throw ValidationException::withMessages([
                'token' => 'Phiên xem trước đã hết hạn hoặc không hợp lệ. Vui lòng tải file và xem trước lại.',
            ]);
        }

        $rows = $preview['rows'];

        DB::transaction(function () use (&$rows): void {
            $categoryMap = $this->categoryMap();
            $existingSkus = $this->existingSkuKeys(array_map(
                static fn (array $row): string => mb_strtolower(trim($row['sku_code']), 'UTF-8'),
                $rows,
            ));

            foreach ($rows as &$row) {
                $categoryKey = mb_strtolower(trim($row['category_name']), 'UTF-8');
                $categories = $categoryMap[$categoryKey] ?? [];

                if (count($categories) !== 1) {
                    throw ValidationException::withMessages([
                        'token' => "Danh mục \"{$row['category_name']}\" đã thay đổi. Vui lòng tải file và xem trước lại.",
                    ]);
                }

                $skuKey = mb_strtolower(trim($row['sku_code']), 'UTF-8');
                if (isset($existingSkus[$skuKey])) {
                    throw ValidationException::withMessages([
                        'token' => "Mã SKU \"{$row['sku_code']}\" vừa được tạo ở nơi khác. Vui lòng tải file và xem trước lại.",
                    ]);
                }

                $row['category_id'] = $categories[0]['id'];
                unset($row['category_name']);
            }
            unset($row);

            foreach ($rows as $row) {
                $this->products->createWithInventory($row);
            }
        });

        Cache::forget($this->cacheKey($token));

        return [
            'imported' => $preview['valid_count'],
            'skipped' => $preview['error_count'],
        ];
    }

    public function downloadTemplate(string $format): StreamedResponse
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray(self::HEADERS, null, 'A1');
        $spreadsheet->getActiveSheet()->freezePane('A2');

        if ($format === 'xlsx') {
            $writer = new Xlsx($spreadsheet);
            $contentType = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
        } elseif ($format === 'csv') {
            $writer = new CsvWriter($spreadsheet);
            $writer->setDelimiter(',');
            $writer->setEnclosure('"');
            $writer->setUseBOM(true);
            $contentType = 'text/csv; charset=UTF-8';
        } else {
            abort(404);
        }

        return response()->streamDownload(
            static function () use ($writer, $spreadsheet): void {
                $writer->save('php://output');
                $spreadsheet->disconnectWorksheets();
            },
            'mau-import-hang-hoa.'.$format,
            ['Content-Type' => $contentType],
        );
    }

    /**
     * @return array{headers: array<string, int>, rows: array<int, array{row_number: int, values: array<string, mixed>, formula_fields: array<int, string>}>}
     */
    private function readFile(UploadedFile $file): array
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $path = $file->getRealPath();
        $expectedType = match ($extension) {
            'csv' => 'Csv',
            'xls' => 'Xls',
            'xlsx' => 'Xlsx',
            default => null,
        };

        if ($expectedType === null) {
            throw ValidationException::withMessages(['file' => 'Chỉ hỗ trợ file .xlsx, .xls hoặc .csv.']);
        }

        if ($path === false) {
            throw ValidationException::withMessages(['file' => 'Không thể đọc file đã tải lên.']);
        }

        if ($expectedType === 'Csv') {
            return $this->readCsvFile($path);
        }

        try {
            $readerType = IOFactory::identify($path);

            if ($readerType !== $expectedType) {
                throw ValidationException::withMessages([
                    'file' => 'Phần mở rộng file không khớp với định dạng nội dung.',
                ]);
            }

            $reader = IOFactory::createReader($readerType);
            $reader->setReadDataOnly(false);

            if ($reader instanceof Csv) {
                $reader->setDelimiter($this->detectCsvDelimiter($path));
                $reader->setEnclosure('"');
                $reader->setInputEncoding('UTF-8');
            }

            $spreadsheet = $reader->load($path);
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Exception $exception) {
            throw ValidationException::withMessages([
                'file' => 'Không đọc được file. Hãy kiểm tra lại định dạng và nội dung.',
            ]);
        }

        try {
            $sheet = $spreadsheet->getSheet(0);
            $highestRow = $sheet->getHighestDataRow();

            if ($highestRow - 1 > self::MAX_ROWS) {
                throw ValidationException::withMessages([
                    'file' => 'File chỉ được có tối đa 500 dòng dữ liệu (không tính dòng tiêu đề).',
                ]);
            }

            $highestColumn = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());
            $headers = [];

            for ($column = 1; $column <= $highestColumn; $column++) {
                $header = $sheet->getCell([$column, 1])->getValue();
                $header = preg_replace('/^\xEF\xBB\xBF/', '', trim((string) $header));
                $header = strtolower($header);

                if ($header !== '') {
                    if (isset($headers[$header])) {
                        throw ValidationException::withMessages([
                            'file' => "Tiêu đề cột \"{$header}\" bị lặp.",
                        ]);
                    }
                    $headers[$header] = $column;
                }
            }

            $rows = [];
            for ($rowNumber = 2; $rowNumber <= $highestRow; $rowNumber++) {
                $values = [];
                $formulaFields = [];

                foreach ($headers as $header => $column) {
                    $cell = $sheet->getCell([$column, $rowNumber]);

                    if ($cell->isFormula()) {
                        $values[$header] = null;
                        $formulaFields[] = $header;

                        continue;
                    }

                    $value = $cell->getValue();
                    if ($header === 'han_su_dung') {
                        $normalizedDate = $this->normalizeDate($value);
                        if ($normalizedDate !== null) {
                            $value = $normalizedDate;
                        }
                    } elseif ($value instanceof DateTimeInterface) {
                        $value = DateTimeImmutable::createFromInterface($value)
                            ->setTimezone(new DateTimeZone(config('app.timezone')))
                            ->format('Y-m-d');
                    }

                    $values[$header] = $value;
                }

                $rows[] = [
                    'row_number' => $rowNumber,
                    'values' => $values,
                    'formula_fields' => $formulaFields,
                ];
            }

            return ['headers' => $headers, 'rows' => $rows];
        } catch (Exception $exception) {
            throw ValidationException::withMessages([
                'file' => 'Không đọc được cấu trúc bảng tính. Hãy kiểm tra lại nội dung file.',
            ]);
        } finally {
            $spreadsheet->disconnectWorksheets();
        }
    }

    /**
     * @return array{headers: array<string, int>, rows: array<int, array{row_number: int, values: array<string, mixed>, formula_fields: array<int, string>}>}
     */
    private function readCsvFile(string $path): array
    {
        $contents = file_get_contents($path);

        if ($contents === false) {
            throw ValidationException::withMessages(['file' => 'Không thể mở file CSV.']);
        }

        if (! mb_check_encoding($contents, 'UTF-8')) {
            $contents = mb_convert_encoding($contents, 'UTF-8', 'Windows-1258');
        }

        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            throw ValidationException::withMessages(['file' => 'Không thể đọc nội dung CSV.']);
        }

        fwrite($handle, $contents);
        rewind($handle);

        try {
            $delimiter = $this->detectCsvDelimiter($path);
            $rawHeaders = fgetcsv($handle, null, $delimiter, '"', '\\');

            if ($rawHeaders === false) {
                throw ValidationException::withMessages(['file' => 'File CSV không có dòng tiêu đề.']);
            }

            $headers = [];
            foreach ($rawHeaders as $index => $rawHeader) {
                $header = preg_replace('/^\xEF\xBB\xBF/', '', trim((string) $rawHeader));
                $header = strtolower($header);

                if ($header === '') {
                    continue;
                }
                if (isset($headers[$header])) {
                    throw ValidationException::withMessages([
                        'file' => "Tiêu đề cột \"{$header}\" bị lặp.",
                    ]);
                }

                $headers[$header] = $index + 1;
            }

            $rows = [];
            $rowNumber = 2;

            while (($rawValues = fgetcsv($handle, null, $delimiter, '"', '\\')) !== false) {
                if ($rowNumber - 1 > self::MAX_ROWS) {
                    throw ValidationException::withMessages([
                        'file' => 'File chỉ được có tối đa 500 dòng dữ liệu (không tính dòng tiêu đề).',
                    ]);
                }

                $values = [];
                foreach ($headers as $header => $column) {
                    $values[$header] = $rawValues[$column - 1] ?? null;
                }

                $rows[] = [
                    'row_number' => $rowNumber,
                    'values' => $values,
                    'formula_fields' => [],
                ];
                $rowNumber++;
            }

            return ['headers' => $headers, 'rows' => $rows];
        } finally {
            fclose($handle);
        }
    }

    private function detectCsvDelimiter(string $path): string
    {
        $handle = fopen($path, 'rb');

        if ($handle === false) {
            throw ValidationException::withMessages(['file' => 'Không thể mở file CSV.']);
        }

        try {
            $line = fgets($handle) ?: '';
        } finally {
            fclose($handle);
        }

        $delimiter = ',';
        $highestColumnCount = 1;

        foreach ([',', ';', "\t"] as $candidate) {
            $columnCount = count(str_getcsv($line, $candidate, '"', '\\'));
            if ($columnCount > $highestColumnCount) {
                $highestColumnCount = $columnCount;
                $delimiter = $candidate;
            }
        }

        return $delimiter;
    }

    /**
     * @param  array<string, array<int, array{id: int, name: string}>>  $categoryMap
     * @param  array{row_number: int, values: array<string, mixed>, formula_fields: array<int, string>}  $sourceRow
     * @return array<string, mixed>
     */
    private function validateRow(array $sourceRow, array $categoryMap): array
    {
        $values = $sourceRow['values'];
        $errors = [];

        foreach ($sourceRow['formula_fields'] as $field) {
            $errors[] = "Cột {$field} không được chứa công thức.";
        }

        $sku = $this->stringValue($values['ma_sku'] ?? null);
        $name = $this->stringValue($values['ten_san_pham'] ?? null);
        $categoryName = $this->stringValue($values['danh_muc'] ?? null);
        $unit = $this->stringValue($values['don_vi_tinh'] ?? null);

        if ($sku === '') {
            $errors[] = 'Mã SKU là bắt buộc.';
        } elseif (mb_strlen($sku, 'UTF-8') > 50) {
            $errors[] = 'Mã SKU tối đa 50 ký tự.';
        }

        if ($name === '') {
            $errors[] = 'Tên sản phẩm là bắt buộc.';
        } elseif (mb_strlen($name, 'UTF-8') > 200) {
            $errors[] = 'Tên sản phẩm tối đa 200 ký tự.';
        }

        $categoryKey = mb_strtolower($categoryName, 'UTF-8');
        $matchingCategories = $categoryMap[$categoryKey] ?? [];
        if ($categoryName === '') {
            $errors[] = 'Danh mục là bắt buộc.';
        } elseif (count($matchingCategories) === 0) {
            $errors[] = "Danh mục \"{$categoryName}\" không tồn tại.";
        } elseif (count($matchingCategories) > 1) {
            $errors[] = "Danh mục \"{$categoryName}\" không thể xác định duy nhất.";
        }

        if ($unit === '') {
            $errors[] = 'Đơn vị tính là bắt buộc.';
        } elseif (mb_strlen($unit, 'UTF-8') > 30) {
            $errors[] = 'Đơn vị tính tối đa 30 ký tự.';
        }

        $costPrice = $this->normalizeNumber($values['gia_von'] ?? null);
        if ($costPrice === null || ! is_numeric($costPrice) || (float) $costPrice < 0) {
            $errors[] = 'Giá vốn phải là số lớn hơn hoặc bằng 0.';
        }

        $sellingPrice = $this->normalizeNumber($values['gia_ban_le'] ?? null);
        if ($sellingPrice === null || ! is_numeric($sellingPrice) || (float) $sellingPrice <= 0) {
            $errors[] = 'Giá bán lẻ phải là số lớn hơn 0.';
        }

        $safetyStock = $this->normalizeNumber($values['ton_toi_thieu'] ?? null);
        if (
            $safetyStock === null
            || ! is_numeric($safetyStock)
            || (float) $safetyStock < 0
            || floor((float) $safetyStock) !== (float) $safetyStock
        ) {
            $errors[] = 'Tồn tối thiểu phải là số nguyên lớn hơn hoặc bằng 0.';
        } elseif ((float) $safetyStock > 4294967295) {
            $errors[] = 'Tồn tối thiểu vượt giới hạn lưu trữ.';
        }

        $shelfLocation = $this->stringValue($values['vi_tri_ke'] ?? null);
        if (mb_strlen($shelfLocation, 'UTF-8') > 50) {
            $errors[] = 'Vị trí kệ tối đa 50 ký tự.';
        }

        $size = $this->stringValue($values['kich_co'] ?? null);
        if (mb_strlen($size, 'UTF-8') > 30) {
            $errors[] = 'Kích cỡ tối đa 30 ký tự.';
        }

        $color = $this->stringValue($values['mau_sac'] ?? null);
        if (mb_strlen($color, 'UTF-8') > 30) {
            $errors[] = 'Màu sắc tối đa 30 ký tự.';
        }

        $expiryInput = $values['han_su_dung'] ?? null;
        $expiryDate = $this->normalizeDate($expiryInput);
        $hasExpiryInput = $expiryInput !== null
            && (! is_string($expiryInput) || trim($expiryInput) !== '');
        if ($hasExpiryInput && $expiryDate === null) {
            $errors[] = 'Hạn sử dụng phải có định dạng ngày hợp lệ.';
        } elseif ($expiryDate !== null && $expiryDate <= today()->toDateString()) {
            $errors[] = 'Hạn sử dụng phải là ngày trong tương lai.';
        }

        $imageInput = $this->stringValue($values['hinh_anh'] ?? null);
        if ($imageError = ProductImageUrlList::validationError($imageInput)) {
            $errors[] = $imageError;
        }

        $attributes = array_filter([
            'size' => $size,
            'color' => $color,
            'exp_date' => $expiryDate,
        ], static fn (?string $value): bool => $value !== null && $value !== '');

        $data = [
            'sku_code' => $sku,
            'name' => $name,
            'category_id' => $matchingCategories[0]['id'] ?? null,
            'category_name' => $categoryName,
            'unit' => $unit,
            'cost_price' => $costPrice,
            'selling_price' => $sellingPrice,
            'safety_stock' => is_numeric($safetyStock) ? (int) $safetyStock : 0,
            'shelf_location' => $shelfLocation !== '' ? $shelfLocation : null,
            'images' => ProductImageUrlList::parse($imageInput),
            'attributes' => $attributes,
        ];

        return [
            'row_number' => $sourceRow['row_number'],
            'sku_key' => $sku !== '' ? mb_strtolower($sku, 'UTF-8') : '',
            'errors' => $errors,
            'data' => $data,
            'display' => [
                'row_number' => $sourceRow['row_number'],
                'sku_code' => $sku,
                'name' => $name,
                'category_name' => $categoryName,
                'details' => [
                    'Đơn vị tính' => $unit,
                    'Giá vốn' => $this->stringValue($values['gia_von'] ?? null),
                    'Giá bán lẻ' => $this->stringValue($values['gia_ban_le'] ?? null),
                    'Tồn tối thiểu' => $this->stringValue($values['ton_toi_thieu'] ?? null),
                    'Vị trí kệ' => $shelfLocation,
                    'Kích cỡ' => $size,
                    'Màu sắc' => $color,
                    'Hạn sử dụng' => $this->stringValue($values['han_su_dung'] ?? null),
                    'URL ảnh' => $imageInput,
                ],
                'errors' => [],
                'valid' => false,
            ],
        ];
    }

    private function normalizeNumber(mixed $value): int|float|string|null
    {
        if (is_int($value) || is_float($value)) {
            return $value;
        }

        if (! is_string($value)) {
            return null;
        }

        $value = trim(str_replace("\u{00A0}", ' ', $value));
        if ($value === '') {
            return null;
        }

        if (preg_match('/^([+-]?)(\d{1,3}(?:[.,]\d{3})+)$/', $value, $matches)) {
            return $matches[1].str_replace([',', '.'], '', $matches[2]);
        }

        if (preg_match('/^([+-]?)(\d{1,3}(?: \d{3})+)$/', $value, $matches)) {
            return $matches[1].str_replace(' ', '', $matches[2]);
        }

        if (preg_match('/^([+-]?)(\d{1,3}(?:\.\d{3})+),(\d+)$/', $value, $matches)) {
            return $matches[1].str_replace('.', '', $matches[2]).'.'.$matches[3];
        }

        if (preg_match('/^([+-]?)(\d{1,3}(?:,\d{3})+)\.(\d+)$/', $value, $matches)) {
            return $matches[1].str_replace(',', '', $matches[2]).'.'.$matches[3];
        }

        if (preg_match('/^([+-]?)(\d+),(\d+)$/', $value, $matches)) {
            return $matches[1].$matches[2].'.'.$matches[3];
        }

        return is_numeric($value) ? $value : null;
    }

    private function normalizeDate(mixed $value): ?string
    {
        $applicationTimezone = new DateTimeZone(config('app.timezone'));

        if ($value instanceof DateTimeInterface) {
            return DateTimeImmutable::createFromInterface($value)
                ->setTimezone($applicationTimezone)
                ->format('Y-m-d');
        }

        if ($value instanceof Stringable) {
            $value = (string) $value;
        }

        if (is_int($value) || is_float($value)) {
            return $this->normalizeExcelSerialDate($value, $applicationTimezone);
        }

        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);
        if ($value === '') {
            return null;
        }

        $dateFormats = [
            '!Y-m-d' => '/^\d{4}-\d{2}-\d{2}$/',
            '!d/m/Y' => '/^\d{2}\/\d{2}\/\d{4}$/',
            '!Y/m/d' => '/^\d{4}\/\d{2}\/\d{2}$/',
            '!d-m-Y' => '/^\d{2}-\d{2}-\d{4}$/',
        ];
        foreach ($dateFormats as $format => $pattern) {
            if (! preg_match($pattern, $value)) {
                continue;
            }

            $date = DateTimeImmutable::createFromFormat($format, $value, $applicationTimezone);
            $issues = DateTimeImmutable::getLastErrors();

            if (
                $date !== false
                && ($issues === false || ($issues['warning_count'] === 0 && $issues['error_count'] === 0))
            ) {
                return $date->format('Y-m-d');
            }
        }

        if (preg_match('/^\d+(?:\.\d+)?$/', $value)) {
            return $this->normalizeExcelSerialDate((float) $value, $applicationTimezone);
        }

        return null;
    }

    private function normalizeExcelSerialDate(float|int $value, DateTimeZone $timezone): ?string
    {
        if (! is_finite((float) $value) || $value < 0 || $value > 2958465) {
            return null;
        }

        return ExcelDate::excelToDateTimeObject((float) $value, $timezone)->format('Y-m-d');
    }

    private function stringValue(mixed $value): string
    {
        if (! is_scalar($value) && ! ($value instanceof Stringable)) {
            return '';
        }

        return trim((string) $value);
    }

    private function isBlankRow(array $values): bool
    {
        foreach ($values as $value) {
            if ($this->stringValue($value) !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array<string, array<int, array{id: int, name: string}>>
     */
    private function categoryMap(): array
    {
        $map = [];

        foreach (Category::query()->get(['id', 'name']) as $category) {
            $key = mb_strtolower(trim($category->name), 'UTF-8');
            $map[$key][] = ['id' => $category->id, 'name' => $category->name];
        }

        return $map;
    }

    /**
     * @param  array<int, string>  $skuKeys
     * @return array<string, true>
     */
    private function existingSkuKeys(array $skuKeys): array
    {
        $wanted = array_fill_keys($skuKeys, true);
        $existing = [];

        if ($wanted === []) {
            return $existing;
        }

        foreach (Product::query()->select('sku_code')->cursor() as $product) {
            $key = mb_strtolower(trim($product->sku_code), 'UTF-8');
            if (isset($wanted[$key])) {
                $existing[$key] = true;
            }
        }

        return $existing;
    }

    private function cacheKey(string $token): string
    {
        return 'product-import-preview:'.hash('sha256', $token);
    }
}
