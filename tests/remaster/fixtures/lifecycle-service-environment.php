<?php
namespace Fuel\Core\Tests\Remaster;
use PHPUnit\Framework\TestCase;
/** Integration endpoints are supplied by the same FUEL_TEST_* variables in CI and local runs. */
final class LifecycleServiceEnvironment
{
    public static function required(string $name,bool $allowEmpty=false): string
    {
        $value=getenv($name);
        if($value===false || (!$allowEmpty && $value==='')) TestCase::markTestSkipped('Set '.$name.' to enable the configured integration service.');
        return $value;
    }
    public static function parameters(string $dsn): array
    {
        $parameters=[];
        foreach(explode(';',substr($dsn,strpos($dsn,':')+1)) as $part)if(str_contains($part,'=')){[$key,$value]=explode('=',$part,2);$parameters[$key]=$value;}
        return $parameters;
    }
    public static function mysql(): array
    {
        $dsn=self::required('FUEL_TEST_MYSQL_DSN');$parameters=self::parameters($dsn);
        TestCase::assertArrayHasKey('host',$parameters,'FUEL_TEST_MYSQL_DSN must specify the service host.');
        TestCase::assertArrayHasKey('dbname',$parameters,'FUEL_TEST_MYSQL_DSN must specify the test database.');
        return ['hostname'=>$parameters['host'],'port'=>(int)($parameters['port']??3306),'socket'=>$parameters['unix_socket']??'','database'=>$parameters['dbname'],'username'=>self::required('FUEL_TEST_MYSQL_USER'),'password'=>self::required('FUEL_TEST_MYSQL_PASSWORD',true),'dsn'=>$dsn];
    }
    public static function redis(): array {return ['hostname'=>self::required('FUEL_TEST_REDIS_HOST'),'port'=>(int)(getenv('FUEL_TEST_REDIS_PORT')?:6379),'timeout'=>2,'database'=>0];}
    public static function memcached(): array {return ['host'=>self::required('FUEL_TEST_MEMCACHED_HOST'),'port'=>(int)(getenv('FUEL_TEST_MEMCACHED_PORT')?:11211)];}
}
