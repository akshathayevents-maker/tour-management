<?php

namespace App\Http\Middleware;

use Closure;
use DateTime;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpFoundation\Response;

/**
 * Old links, bots and typing in the address bar must never end in an error
 * page. Filters in an address that cannot mean anything are ignored, and text
 * the database would choke on is cleaned before any page reads it.
 */
class CleanInput
{
    /** The only filters that are lists. */
    private const LISTS = ['show', 'ids'];

    private const DATES = ['date', 'available_from', 'available_to', 'from', 'to'];

    public function handle(Request $request, Closure $next): Response
    {
        $request->query->replace($this->filters($this->text($request->query->all())));

        if (! $request->isMethodSafe()) {
            $body = $request->isJson() ? $request->json() : $request->request;

            if ($body instanceof InputBag) {
                $body->replace($this->text($body->all()));
            }
        }

        return $next($request);
    }

    private function filters(array $query): array
    {
        return array_filter($query, fn (mixed $value, string|int $name) => match (true) {
            in_array($name, self::LISTS, true) => ! is_array($value) || array_filter($value, is_array(...)) === [],
            is_array($value) => false,
            in_array($name, self::DATES, true) => blank($value) || $this->isDate($value),
            default => true,
        }, ARRAY_FILTER_USE_BOTH);
    }

    private function isDate(string $value): bool
    {
        $date = DateTime::createFromFormat('!Y-m-d', $value);

        return $date && $date->format('Y-m-d') === $value && $date->format('Y') >= 1900 && $date->format('Y') <= 2200;
    }

    /** Postgres refuses zero bytes and broken characters. */
    private function text(array $values): array
    {
        return array_map(fn (mixed $value) => match (true) {
            is_array($value) => $this->text($value),
            is_string($value) => str_replace("\0", '', mb_scrub($value, 'UTF-8')),
            default => $value,
        }, $values);
    }
}
