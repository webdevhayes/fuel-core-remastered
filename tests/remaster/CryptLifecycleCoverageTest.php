<?php
namespace Fuel\Core\Tests\Remaster;

use Fuel\Core\Crypt;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CryptLifecycleCoverageTest extends TestCase
{
    private array $state;
    private $configuration;
    private array $loadedConfigFiles;
    private const KEY = 'e9fb7405ce10a96c76a9d279d5260ce4cb9ceca8774beec90da6f61d8bd2b8af';
    private const LEGACY = ['crypto_key'=>'9Kgt0c4LIb1g8GIhyAjnEg','crypto_iv'=>'PuMQGc0vA-ykX_QShEKRgw','crypto_hmac'=>'Pfk4CY2qc_okomcUH8MuIG1M'];
    private const CIPHERTEXT = 'LO01JUJcY4z-BiQeWuOMxaEl9JYJjmLeoZCLgXqMVmtZSXpwN0NPSnJIblRmV0VvZHJKZjUycE5NNWRPOU5EdWlxTjR3MnJMMUtJx';

    protected function setUp(): void
    {
        $this->configuration = \Config::get('crypt');
        $this->loadedConfigFiles = \Config::$loaded_files;
        // Set keys before autoload invokes Crypt::_init(), avoiding random configuration writes.
        \Config::set('crypt', ['legacy'=>self::LEGACY,'sodium'=>['cipherkey'=>self::KEY]]);
        class_exists(Crypt::class);
        foreach (['defaults','_instances'] as $name) {
            $property = new \ReflectionProperty(Crypt::class, $name);
            $this->state[$name] = $property->getValue();
            $property->setValue(null, $name === 'defaults' ? \Config::get('crypt') : []);
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->state as $name=>$value) (new \ReflectionProperty(Crypt::class, $name))->setValue(null,$value);
        \Config::set('crypt',$this->configuration);
        \Config::$loaded_files = $this->loadedConfigFiles;
    }

    public function testRandomizedAuthenticatedEncryptionAndNamedInstances(): void
    {
        $crypt = Crypt::forge('coverage-crypt');
        self::assertSame($crypt,Crypt::instance('coverage-crypt'));
        self::assertSame($crypt,Crypt::forge('coverage-crypt',['legacy'=>[]]));
        self::assertNotSame($crypt,Crypt::instance('coverage-other'));
        foreach (['',"binary\0payload\xff",str_repeat('large secret ',20000)] as $plain) {
            $first = $crypt->encode($plain);
            self::assertStringStartsWith('S:',$first);
            self::assertNotSame($first,$crypt->encode($plain));
            self::assertSame($plain,$crypt->decode($first));
            self::assertSame($plain,Crypt::decode(Crypt::encode($plain,self::KEY),self::KEY));
            self::assertFalse($crypt->decode($first,str_repeat('a',64)));
            $raw = \ParagonIE\Fuel\Base64UrlSafe::decode(substr($first,2));
            $raw[56] = chr(ord($raw[56]) ^ 1);
            self::assertFalse($crypt->decode('S:'.\ParagonIE\Fuel\Base64UrlSafe::encode($raw)));
        }
        self::assertSame('', $crypt->decode(''));
        self::assertNull($crypt->decode(null));
        self::assertSame('0',$crypt->decode('0'));
    }

    public function testLegacyAuthenticatedFixtureAndTampering(): void
    {
        // These fixtures use 16-byte keys and IVs accepted by phpseclib3.
        $crypt = Crypt::forge('coverage-legacy');
        self::assertSame('This is a string to encrypt',$crypt->decode(self::CIPHERTEXT));
        // Fresh CBC instances prevent continuous-buffer state leaking between messages.
        self::assertSame('This is a string to encrypt',Crypt::forge('coverage-legacy-key')->legacy_decode(self::CIPHERTEXT,substr(base64_decode(strtr(self::LEGACY['crypto_key'],'-_','+/')),0,16),128));
        self::assertFalse(Crypt::forge('coverage-legacy-tamper')->legacy_decode('A'.substr(self::CIPHERTEXT,1)));
    }

    public function testMissingLegacyKeysAreRejected(): void
    {
        $this->expectException(\FuelException::class);
        Crypt::forge('coverage-no-legacy',['legacy'=>[]])->decode('old ciphertext');
    }

    public function testUnknownMethodsAreRejected(): void
    {
        $this->expectException(\ErrorException::class);
        Crypt::instance()->unknownCryptOperation();
    }

    public static function invalidCryptoInputs(): array
    {
        return [['split_message',['short']],['hkdfBlake2b',['key',-1]],['hkdfBlake2b',['key',8161]],['raw_keyed_hash',['data',str_repeat('k',32),15]],['raw_keyed_hash',['data',str_repeat('k',32),65]],['verify_mac',['short','data',str_repeat('k',32)]]];
    }

    #[DataProvider('invalidCryptoInputs')]
    public function testPrimitiveValidationRejectsMalformedInputs(string $method,array $args): void
    {
        $this->expectException(\FuelException::class);
        (new \ReflectionMethod(Crypt::class,$method))->invokeArgs(null,$args);
    }

    public function testKeyDerivationSeparatesContextsAndHonoursRequestedLength(): void
    {
        $method = new \ReflectionMethod(Crypt::class,'hkdfBlake2b');
        $a = $method->invoke(null,'input material',70,'first');
        self::assertSame(70,strlen($a));
        self::assertSame($a,$method->invoke(null,'input material',70,'first'));
        self::assertNotSame($a,$method->invoke(null,'input material',70,'second'));
        self::assertSame('', $method->invoke(null,'input material',0));
        $compare = new \ReflectionMethod(Crypt::class,'secure_compare');
        self::assertFalse($compare->invoke(null,'short','longer'));
        self::assertFalse($compare->invoke(null,'same','diff'));
        self::assertTrue($compare->invoke(null,'same','same'));
    }

    public function testInitializationMigratesLegacyKeysAndCreatesPersistentSodiumKey(): void
    {
        $root = FUEL_TEST_TMP.'crypt-config-'.bin2hex(random_bytes(4)).DS;
        mkdir($root.'config',0700,true);
        $path = $root.'config/crypt.php';
        file_put_contents($path,'<?php return [];');
        $property = new \ReflectionProperty(\Finder::class,'instance');
        $finder = $property->getValue();
        $property->setValue(null,\Finder::forge([$root,APPPATH,COREPATH]));
        try {
            $migration = self::LEGACY;
            $migration['crypto_key'] .= '==';
            $migration['crypto_iv'] .= '==';
            \Config::set('crypt',$migration);
            Crypt::_init();
            $saved = require $path;
            self::assertSame($migration,$saved['legacy']);
            self::assertArrayNotHasKey('crypto_key',$saved);
            self::assertSame(64,strlen($saved['sodium']['cipherkey']));
            self::assertSame('persisted',Crypt::decode(Crypt::encode('persisted')));
            \Config::set('crypt',$saved);
            Crypt::_init();
            self::assertSame($saved,require $path);
        } finally {
            $property->setValue(null,$finder);
        }
    }
    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    #[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
    public function testLegacySodiumCapabilityCallsCompatibilityFunctionAndMissingCapabilityPreservesBuffer(): void
    {
        require __DIR__.'/fixtures/crypt-lifecycle-sodium-boundary.php';
        $method=new \ReflectionMethod(Crypt::class,'memzero');$value='temporary fixture secret';$method->invokeArgs(null,[&$value]);
        // call_user_func invokes the legacy function with a value copy; preserve that compatibility behavior.
        self::assertSame('temporary fixture secret',$value);self::assertSame(1,$GLOBALS['crypt_lifecycle_legacy_calls']);
        $GLOBALS['crypt_lifecycle_legacy_sodium']=false;$value='unchanged fixture';$method->invokeArgs(null,[&$value]);
        self::assertSame('unchanged fixture',$value);self::assertSame(1,$GLOBALS['crypt_lifecycle_legacy_calls']);
    }
    public function testUnwritableConfigDisplaysGeneratedKeysAndTerminates(): void
    {
        $outputFile=FUEL_TEST_TMP.'crypt-readonly-'.bin2hex(random_bytes(6));$active=\PHPUnit\Runner\CodeCoverage::instance()->isActive();
        $process=proc_open([PHP_BINARY,'-d','pcov.enabled=0','-d','display_errors=stderr',__DIR__.'/fixtures/crypt-lifecycle-readonly.php',COREPATH,$outputFile,$active?'coverage':'plain'],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
        self::assertIsResource($process);$html=stream_get_contents($pipes[1]);$errors=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);self::assertSame(0,proc_close($process),$errors);self::assertSame('',$errors);
        try {
            $state=json_decode(file_get_contents($outputFile.'.json'),true,512,JSON_THROW_ON_ERROR);
            self::assertTrue($state['unchanged']);self::assertTrue($state['terminated']);self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/D',$state['key']);
            self::assertStringContainsString('<title>Crypto key error</title>',$html);self::assertStringContainsString('No write access to APPPATH/config/crypt.php.',$html);self::assertStringContainsString($state['key'],$html);
            if($active){$raw=unserialize(file_get_contents($outputFile),['allowed_classes'=>false]);self::assertIsArray($raw);\PHPUnit\Runner\CodeCoverage::instance()->codeCoverage()->append(\SebastianBergmann\CodeCoverage\Data\RawCodeCoverageData::fromLineCoverage($raw),self::class.'::'.__FUNCTION__);}
        } finally {if(is_file($outputFile))unlink($outputFile);if(is_file($outputFile.'.json'))unlink($outputFile.'.json');}
    }
    public function testInvalidTopLevelLegacyKeysAreNotConverted(): void
    {
        \Config::set('crypt',['crypto_key'=>'bad','sodium'=>['cipherkey'=>self::KEY]]);
        Crypt::_init();
        $defaults = (new \ReflectionProperty(Crypt::class,'defaults'))->getValue();
        self::assertArrayNotHasKey('legacy',$defaults);
        self::assertSame('bad',$defaults['crypto_key']);
        self::assertSame('usable',Crypt::decode(Crypt::encode('usable')));
    }}
