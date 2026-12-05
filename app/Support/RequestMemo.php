<?php

namespace App\Support;

use Closure;

/**
 * A value worked out once per request and kept on the request itself: the menus, their counts and what the menu
 * shows are asked for several times while one page is drawn (Filament builds the menu again for the sidebar, the top
 * bar and the page), and each time would run the same queries. Kept on the request, not in a static, so the next
 * request starts empty; anything written to the database in the middle of a request drops everything (written()).
 */
class RequestMemo
{
    private const ATTRIBUTE = 'gaiacp.memo';

    /**
     * @template T
     *
     * @param  Closure(): T  $value
     * @return T
     */
    public static function remember(string $key, Closure $value): mixed
    {
        $request = request();
        $memo = $request->attributes->get(self::ATTRIBUTE, []);

        if (! array_key_exists($key, $memo)) {
            $result = $value();
            // Read again: $value() may have remembered values of its own
            $memo = $request->attributes->get(self::ATTRIBUTE, []);
            $memo[$key] = $result;
            $request->attributes->set(self::ATTRIBUTE, $memo);
        }

        return $memo[$key];
    }

    /**
     * A query ran: one that writes (insert, update, delete, also without a model) forgets everything, so an action
     * that changes something and draws the page again shows what is there now. The session's and the cache's own
     * tables don't count: they are written on every page and nothing remembered here reads them.
     */
    public static function written(string $sql): void
    {
        if (preg_match('/^\s*(?:insert|update|delete|replace|truncate)\b(?!.*?["`\s](?:sessions|cache|cache_locks)["`\s])/is', $sql)) {
            self::forget();
        }
    }

    public static function forget(): void
    {
        request()->attributes->remove(self::ATTRIBUTE);
    }
}
