<?php
use PHPUnit\Framework\TestCase;
class CoverageFinderCache extends Fuel\Core\Finder
{
    public function cache_entry($name,$data=null,$lifetime=null){return $this->cache($name,$data,$lifetime);}
}
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
#[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
final class FinderCacheLifecycleCoverageTest extends TestCase
{
    public function testPathOrderingFlashPathsAndInvalidInsertionPositions(): void
    {
        $finder=Finder::forge(['/first']);$finder->add_path('/front',-1)->add_path('/middle',1)->flash('/flash');
        self::assertSame(['/flash/','/front/','/middle/','/first/'],$finder->paths());
        self::assertSame(['/alpha/','/beta/'],$finder->prep_paths(['/alpha','/beta/']));$finder->clear_flash();
        $this->expectException(OutOfBoundsException::class);$finder->add_path('/last',20);
    }
    public function testNamespacelessLookupSkipsFlashAndCacheRoundTripsTheActualLocatedPath(): void
    {
        $root=FUEL_TEST_TMP.'finder-lifecycle/';mkdir($root.'views',0700,true);file_put_contents($root.'views/example.php','example');
        Config::set('cache_dir',$root.'cache/');Config::set('cache_lifetime',3600);
        $finder=CoverageFinderCache::forge([$root]);$finder->read_cache('entry');
        self::assertSame($root.'views/example.php',$finder->locate('views','::example'));
        $finder->write_cache('entry');self::assertFileExists($root.'cache/entry.pathcache');
        $loaded=CoverageFinderCache::forge([$root]);$loaded->read_cache('entry');
        self::assertSame($root.'views/example.php',$loaded->locate('views','::example'));
        self::assertSame(['actual'=>'data'],$finder->cache_entry('raw',['actual'=>'data']) ? $finder->cache_entry('raw'):null);
        touch($root.'cache/raw.pathcache',time()-100);clearstatcache();self::assertNull($finder->cache_entry('raw',null,1));self::assertFileDoesNotExist($root.'cache/raw.pathcache');
    }
    public function testCorruptPathCachesAreIgnoredAndUnwritableCachesFailWithoutHidingTheLookup(): void
    {
        $root=FUEL_TEST_TMP.'finder-errors/';mkdir($root,0700,true);Config::set('cache_dir',$root);$finder=CoverageFinderCache::forge();$finder->read_cache('none');
        file_put_contents($root.'bad.pathcache','invalid serialized data');
        set_error_handler(static function($severity,$message,$file,$line){throw new PhpErrorException($message,0,$severity,$file,$line);});
        try{
            self::assertNull($finder->cache_entry('bad'));
            chmod($root,0500);self::assertFalse($finder->cache_entry('unwritable',['data']));
            touch($root.'bad.pathcache',time()-100);clearstatcache();self::assertNull($finder->cache_entry('bad',null,1));
        }finally{chmod($root,0700);restore_error_handler();}
    }
}
