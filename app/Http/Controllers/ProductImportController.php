<?php

namespace App\Http\Controllers;

use App\Services\ProductImportService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductImportController extends Controller
{
    public function index(): View
    {
        return view('products.import');
    }

    public function downloadTemplate(string $format, ProductImportService $service): StreamedResponse
    {
        return $service->downloadTemplate($format);
    }

    public function preview(Request $request, ProductImportService $service): View
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'max:5120'],
        ], [
            'file.required' => 'Vui lòng chọn file cần import.',
            'file.max' => 'Dung lượng file tối đa là 5 MB.',
        ]);

        $preview = $service->preview($validated['file']);
        $token = $service->rememberPreview((int) Auth::id(), $preview);

        return view('products.import', [
            'preview' => $preview,
            'token' => $token,
        ]);
    }

    public function confirm(Request $request, ProductImportService $service): RedirectResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string', 'max:100'],
        ]);

        try {
            $result = $service->confirm($validated['token'], (int) Auth::id());
        } catch (QueryException $exception) {
            report($exception);

            return redirect('/products/import')
                ->withErrors(['import' => 'Không thể lưu đợt import. Dữ liệu chưa được ghi; vui lòng xem trước file lại.']);
        } catch (ValidationException $exception) {
            throw $exception;
        }

        return redirect('/products')->with(
            'success',
            "Import thành công {$result['imported']} dòng; bỏ qua {$result['skipped']} dòng lỗi.",
        );
    }
}
