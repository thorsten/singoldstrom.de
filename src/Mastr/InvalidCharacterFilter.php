<?php

declare(strict_types=1);

namespace App\Mastr;

use Override;
use php_user_filter;

/**
 * Stream filter that drops references to characters XML does not allow (e.g. "&#x02;", a control character typed into
 * a unit name). One of them makes the whole export unreadable. Works on the raw bytes of UTF-8 and UTF-16LE files;
 * everything else passes unchanged, so the strict parser still stops at any other error.
 */
final class InvalidCharacterFilter extends php_user_filter
{
    private const string NAME = 'mastr.invalid_character';

    /** Longer than any character reference in UTF-16, so none is cut in two between chunks */
    private const int MAX_BYTES = 40;

    private string $rest = '';

    /** Path that reads the file through the filter */
    public static function path(string $file): string
    {
        if (!in_array(self::NAME, stream_get_filters(), true)) {
            stream_filter_register(self::NAME, self::class);
        }

        return 'php://filter/read=' . self::NAME . '/resource=' . $file;
    }

    /**
     * @param resource $in
     * @param resource $out
     * @param int $consumed
     */
    #[Override]
    public function filter($in, $out, &$consumed, bool $closing): int
    {
        $data = $this->rest;
        $this->rest = '';
        while (null !== ($bucket = stream_bucket_make_writeable($in))) {
            $consumed += $bucket->datalen;
            $data .= $bucket->data;
        }

        if (!$closing) {
            $start = strrpos(substr($data, -self::MAX_BYTES), '&');
            if (false !== $start) {
                $start += max(0, strlen($data) - self::MAX_BYTES);
                $this->rest = substr($data, $start);
                $data = substr($data, 0, $start);
            }
        }
        if ('' === $data) {
            return PSFS_FEED_ME;
        }

        if (!is_resource($this->stream)) {
            return PSFS_ERR_FATAL;
        }
        stream_bucket_append($out, stream_bucket_new($this->stream, self::clean($data)));

        return PSFS_PASS_ON;
    }

    private static function clean(string $data): string
    {
        return (string) preg_replace_callback(
            '/&(\x00?)#\1((?:[0-9A-Za-z]\1){1,12});\1/',
            static fn(array $match): string => self::isAllowed(str_replace("\0", '', $match[2])) ? $match[0] : '',
            $data,
        );
    }

    private static function isAllowed(string $reference): bool
    {
        $code = 'x' === $reference[0] ? (int) hexdec(substr($reference, 1)) : (int) $reference;

        return (
            in_array($code, [0x9, 0xA, 0xD], true)
            || $code >= 0x20
            && $code <= 0xD7FF
            || $code >= 0xE000
            && $code <= 0xFFFD
            || $code >= 0x10000
            && $code <= 0x10FFFF
        );
    }
}
