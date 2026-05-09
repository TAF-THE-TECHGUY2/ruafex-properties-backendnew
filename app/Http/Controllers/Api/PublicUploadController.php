<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PublicUploadController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'max:10240'],
            'folder' => ['nullable', 'string', 'max:120'],
        ]);

        $folder = (string) Str::of($validated['folder'] ?? 'uploads')
            ->replaceMatches('/[^A-Za-z0-9\/_-]/', '')
            ->replaceMatches('/^[\.\/]+/', '');

        $file = $request->file('file');
        $extension = $file->getClientOriginalExtension() ?: $file->extension() ?: 'bin';
        $filename = now()->format('YmdHis').'-'.Str::random(10).'.'.$extension;
        $path = trim($folder.'/'.$filename, '/');

        Storage::disk('public')->putFileAs(
            dirname($path),
            $file,
            basename($path),
        );

        return response()->json([
            'ok' => true,
            'path' => $path,
            'url' => url('/api/uploads/'.$path),
            'originalName' => $file->getClientOriginalName(),
            'mimeType' => $file->getClientMimeType(),
        ], 201);
    }

    public function show(string $path): StreamedResponse|JsonResponse
    {
        $cleanPath = trim($path, '/');

        if ($cleanPath === '' || Str::contains($cleanPath, ['..', '\\'])) {
            return response()->json([
                'message' => 'Invalid file path',
            ], 400);
        }

        if (! Storage::disk('public')->exists($cleanPath)) {
            return response()->json([
                'message' => 'File not found',
            ], 404);
        }

        return Storage::disk('public')->response($cleanPath);
    }
}
