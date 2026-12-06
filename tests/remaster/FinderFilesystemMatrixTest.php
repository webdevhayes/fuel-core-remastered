<?php
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
final class FinderFilesystemMatrixTest extends TestCase {
 public static function cases(): array {
 $cases=[];foreach(['views','tasks','config','lang','assets'] as $dir)foreach(['alpha','beta','nested_name','0','cafe'] as $name)foreach([true,false] as $exists)$cases[]=[$dir,$name,$exists];return $cases;
 }
 #[DataProvider('cases')]
 public function testFilesystemLookup(string $directory,string $name,bool $exists): void {
 $root=FUEL_TEST_TMP.'finder-'.bin2hex(random_bytes(8)).DS;
 mkdir($root.$directory,0700,true);
 $file=$root.$directory.DS.$name.'.php';
 if($exists)file_put_contents($file,'<?php return true;');
 $finder=\Fuel\Core\Finder::forge([$root]);
 try {
 self::assertSame([$root],$finder->paths());
 self::assertSame($exists?[$file]:[],$finder->list_files($directory));
 self::assertSame($exists?$file:false,$finder->locate($directory,$name,'.php',false,false));
 self::assertSame($exists?[$file]:[],$finder->locate($directory,$name,'.php',true,false));
 self::assertSame($finder,$finder->remove_path($root));
 self::assertSame([],$finder->paths());
 }finally{if(is_file($file))unlink($file);rmdir($root.$directory);rmdir($root);}
 }
}
