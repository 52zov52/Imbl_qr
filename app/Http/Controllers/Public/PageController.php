<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Page;
use App\PageStatus;
use App\Services\AnalyticsService;
use App\Support\PageDocument;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class PageController extends Controller
{
    public function __construct(private AnalyticsService $analytics) {}

    public function show(Request $request, string $publicId): View
    {
        /** @var Page $page */
        $page = Page::query()
            ->with(['categories:id,name,slug,color', 'tags:id,name,slug', 'qrCode'])
            ->where('public_id', $publicId)
            ->where('status', PageStatus::Published->value)
            ->firstOrFail();

        $publishedDocument = $page->published_document;
        if (! is_array($publishedDocument)) {
            abort(404);
        }

        $document = PageDocument::normalize($publishedDocument);
        $viaQr = $request->input('src') === 'qr';

        $this->analytics->recordView($page, $viaQr, $page->qrCode);

        $relatedPages = Page::query()
            ->catalogVisible()
            ->whereKeyNot($page->id)
            ->whereHas('categories', function ($builder) use ($page): void {
                $builder->whereIn('categories.id', $page->categories->pluck('id'));
            })
            ->with('qrCode:id,page_id,token')
            ->limit(3)
            ->get();

        return view('public.page', [
            'page' => $page,
            'document' => $document,
            'relatedPages' => $relatedPages,
            'isPreview' => false,
        ]);
    }
}
