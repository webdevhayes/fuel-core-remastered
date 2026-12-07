<?php
namespace Fuel\Core\Tests\Remaster;

// External filesystem boundary for providers which cannot implement touch() or
// reject chmod(). The image bytes still pass through GD's actual PNG encoder.
final class ImageLifecycleStream
{
    public $context;
    public static string $mode='touch';
    public static string $bytes='';
    public function stream_open($path,$mode,$options,&$opened): bool { self::$bytes=''; return true; }
    public function stream_write($bytes): int { self::$bytes.=$bytes; return strlen($bytes); }
    public function stream_flush(): bool { return true; }
    public function stream_close(): void {}
    public function stream_stat(): array { return ['mode'=>0100600,'size'=>strlen(self::$bytes)]; }
    public function url_stat($path,$flags): array
    {
        return ['mode'=>empty(parse_url($path,PHP_URL_PATH)) ? 0040700 : 0100600,'size'=>strlen(self::$bytes)];
    }
    public function stream_metadata($path,$option,$value): bool
    {
        if($option===STREAM_META_TOUCH && self::$mode==='touch') { throw new \RuntimeException('Provider does not support touch.'); }
        if($option===STREAM_META_ACCESS && self::$mode==='permission exception') { throw new \PhpErrorException('Provider denied permissions.'); }
        return !($option===STREAM_META_ACCESS && self::$mode==='permission false');
    }
}
