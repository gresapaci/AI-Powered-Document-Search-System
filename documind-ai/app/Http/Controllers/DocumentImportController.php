<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;

class DocumentImportController extends Controller
{
    /** Whether a converter is configured, so the UI can hide a broken form. */
    public function status(Organization $organization)
    {
        Gate::authorize('uploadDocuments', $organization);

        return response()->json(['available' => self::available()]);
    }

    public static function available(): bool
    {
        return (bool) (config('documind_advanced.converter_url')
            && config('documind_advanced.converter_token'));
    }

    public function store(Request $request, Organization $organization)
    {
        Gate::authorize('uploadDocuments', $organization);
        $v = $request->validate([
            'file' => 'required|file|mimes:pdf,docx,xlsx,txt|max:10240',
            'ocr' => 'sometimes|boolean', 'title' => 'nullable|string|max:255',
            'author' => 'nullable|string|max:255', 'document_date' => 'nullable|date_format:Y-m-d',
        ]);
        $file = $request->file('file');
        $kind = strtolower($file->getClientOriginalExtension());
        abort_unless(in_array($kind, ['pdf', 'docx', 'xlsx', 'txt'], true), 422);
        $base = config('documind_advanced.converter_url');
        $token = config('documind_advanced.converter_token');
        abort_unless($base && $token, 503,
            'Import & OCR is not available in this deployment.');
        $url = rtrim($base, '/').'/convert?'.http_build_query([
            'kind' => $kind, 'ocr' => ! empty($v['ocr']) ? 'true' : 'false',
        ]);
        $response = Http::withToken($token)->connectTimeout(5)->timeout(200)
            ->withBody(file_get_contents($file->getRealPath()), 'application/octet-stream')
            ->post($url);
        abort_unless($response->successful(), 422, 'Conversion failed. Check the source file.');
        $pdf = $response->body();
        abort_unless(str_starts_with($pdf, '%PDF-') && strlen($pdf) <= 10 * 1024 * 1024,
            422, 'Invalid or oversized converted PDF.');
        $temp = tempnam(sys_get_temp_dir(), 'dm-import-');
        abort_unless($temp !== false, 503);
        try {
            abort_unless(file_put_contents($temp, $pdf) === strlen($pdf), 503);
            // Store only a derived PDF; the source file stays with the user.
            $name = mb_substr(basename($file->getClientOriginalName()), 0, 180);
            if ($kind !== 'pdf') {
                $name .= '.pdf';
            }
            $metadata = array_intersect_key($v, array_flip(['title', 'author', 'document_date']));
            $internal = Request::create('/', 'POST', $metadata, [], [
                'file' => new UploadedFile($temp, $name, 'application/pdf', null, true),
            ]);
            $internal->setUserResolver(fn () => $request->user());
            Gate::authorize('uploadDocuments', $organization);

            return app(DocumentController::class)->store($internal, $organization);
        } finally {
            @unlink($temp);
        }
    }
}
