<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CsrfSettingsBoundaryMatrixTest extends TestCase
{
    public static function invalid(): array
    {
        $cases = [];
        foreach ([
            'csrf_token_key'=>['', '1token', 'a b', 'a.b', str_repeat('a',129), null, [], true],
            'csrf_key_id'=>['', '1key', 'a b', 'a.b', str_repeat('a',33), null, [], 'missing'],
            'csrf_keys'=>[[], null, false, ['current'=>'short'], ['current'=>str_repeat('a',1025)], ['current'=>123], ['current'=>str_repeat('a',32),'bad.id'=>str_repeat('b',32)], array_fill_keys(['current','a','b','c','d','e','f','g','h'],str_repeat('a',32))],
            'csrf_token_ttl'=>[0,-1,86401,'7200',1.5,null,false,[]],
        ] as $key=>$values) {
            foreach ($values as $value) {
                $cases[] = [$key,$value];
            }
        }
        return $cases;
    }

    private function withSettings(array $overrides, callable $callback): void
    {
        $old = \Config::get('security');
        try {
            $settings = ['csrf_mode'=>'session','csrf_token_key'=>'fuel_csrf_token','csrf_key_id'=>'current','csrf_keys'=>['current'=>str_repeat('a',32)],'csrf_token_ttl'=>7200];
            \Config::set('security', array_replace((array)$old,$settings,$overrides));
            $callback();
        } finally {
            \Config::set('security',$old);
        }
    }

    #[DataProvider('invalid')]
    public function testInvalidSettingsFailClosed(string $key, mixed $value): void
    {
        $this->withSettings([$key=>$value], function () {
            $this->expectException(\Fuel\Core\SecurityException::class);
            (new ReflectionMethod(\Fuel\Core\Security::class,'session_csrf_settings'))->invoke(null);
        });
    }

    public static function valid(): array
    {
        return [[1,32],[1,1024],[86400,32],[86400,1024],[7200,64],[2,33],[60,128],[3600,256]];
    }

    #[DataProvider('valid')]
    public function testValidSettings(int $ttl,int $length): void
    {
        $keys = ['current'=>str_repeat('a',$length)];
        $this->withSettings(['csrf_token_ttl'=>$ttl,'csrf_keys'=>$keys], function () use ($ttl,$keys) {
            self::assertSame(['keys'=>$keys,'key_id'=>'current','ttl'=>$ttl], (new ReflectionMethod(\Fuel\Core\Security::class,'session_csrf_settings'))->invoke(null));
        });
    }

    public static function malformed(): array
    {
        return [[false],[true],[0],[1],[''],['v1'],[[]],[str_repeat('a',257)],['v2.current.1.'.str_repeat('a',64).'.'.str_repeat('b',64)],['v1.current.0.'.str_repeat('a',64).'.'.str_repeat('b',64)]];
    }

    #[DataProvider('malformed')]
    public function testMalformedTokenRejected(mixed $value): void
    {
        $this->withSettings([], function () use ($value) {
            self::assertFalse(\Fuel\Core\Security::check_token($value));
        });
    }
}
