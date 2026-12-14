<?php

namespace App\Http\Controllers;

use App\Services\SearchService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The search box at the top of every page, and the page with all its results. */
class SearchController extends Controller
{
    private const IN_BOX = 4;

    private const ON_PAGE = 50;

    public function __invoke(Request $request, SearchService $search): View|RedirectResponse
    {
        $text = $request->query('q');
        $text = is_string($text) ? mb_substr(trim($text), 0, 100) : '';
        $inBox = $request->boolean('box');
        $result = $search->find($text, $inBox ? self::IN_BOX : self::ON_PAGE);

        // Pressing Enter on a search with one answer opens it.
        if (! $inBox && $result['total'] === 1) {
            return redirect()->to($result['groups']->first()['rows'][0]['url']);
        }

        return view($inBox ? 'search._results' : 'search.index', [
            ...$result, 'text' => $text, 'inBox' => $inBox, 'isEnough' => $search->isEnough($text),
        ]);
    }
}
