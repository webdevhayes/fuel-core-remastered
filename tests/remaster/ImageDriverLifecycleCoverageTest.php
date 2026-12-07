<?php
namespace Fuel\Core\Tests\Remaster;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PHPUnit\Runner\CodeCoverage;
use SebastianBergmann\CodeCoverage\Data\RawCodeCoverageData;

final class ImageDriverLifecycleCoverageTest extends TestCase
{
    private string $source;
    private string $watermark;
    private array $configuration;
    protected function setUp(): void
    {
        class_exists('Image');
        $this->configuration=\Config::get('image');
        $this->source=FUEL_TEST_TMP.'tmp/image-source-'.bin2hex(random_bytes(6)).'.png';
        $image=imagecreatetruecolor(12,8);
        imagefill($image,0,0,imagecolorallocate($image,255,0,0));
        imagefilledrectangle($image,6,0,11,7,imagecolorallocate($image,0,0,255));
        imagesetpixel($image,0,0,imagecolorallocate($image,255,255,255));
        imagesetpixel($image,11,7,imagecolorallocate($image,0,0,0));
        imagepng($image,$this->source);
        $this->watermark=FUEL_TEST_TMP.'tmp/image-watermark-'.bin2hex(random_bytes(6)).'.png';
        $mark=imagecreatetruecolor(2,2);
        imagefill($mark,0,0,imagecolorallocate($mark,0,255,0));
        imagepng($mark,$this->watermark);
    }
    protected function tearDown(): void { \Config::set('image',$this->configuration); }
    private function driver(string $name,array $configuration=[]): \Fuel\Core\Image_Driver
    {
        return \Image::forge($configuration+['driver'=>$name,'debug'=>false,'persistence'=>true,'clear_queue'=>true,'quality'=>80,'bgcolor'=>null,'temp_dir'=>FUEL_TEST_TMP.'tmp/','temp_append'=>'image-test-'],$this->source);
    }
    private function save($driver,string $extension='png'): string
    {
        $file=FUEL_TEST_TMP.'tmp/image-result-'.bin2hex(random_bytes(6)).'.'.$extension;
        $driver->save($file);
        return $file;
    }
    private function dimensions(string $file): array { $size=getimagesize($file); return [$size[0],$size[1]]; }
    private function pixel(string $file,int $x,int $y): array
    {
        $image=imagecreatefromstring(file_get_contents($file));
        return imagecolorsforindex($image,imagecolorat($image,$x,$y));
    }
    public static function drivers(): array { return [['gd'],['imagick']]; }

    #[DataProvider('drivers')]
    public function testLoadSaveAndReturnSizesPreservePixels(string $name): void
    {
        $driver=$this->driver($name);
        self::assertSame('png',$driver->extension());
        self::assertSame(['width'=>12,'height'=>8],(array)$driver->sizes());
        self::assertSame(['width'=>2,'height'=>2],(array)$driver->sizes($this->watermark));
        $file=$this->save($driver);
        self::assertSame([12,8],$this->dimensions($file));
        $pixel=$this->pixel($file,2,2);
        self::assertSame([255,0,0],[$pixel['red'],$pixel['green'],$pixel['blue']]);
        self::assertSame($driver,$driver->reload());
        self::assertSame([12,8],array_values((array)$driver->sizes()));
    }
    #[DataProvider('resizeCases')]
    public function testResizeHandlesAspectRatiosPercentagesAndPadding(string $name,$width,$height,bool $keep,bool $pad,array $expected): void
    {
        $driver=$this->driver($name);
        $driver->resize($width,$height,$keep,$pad);
        self::assertSame($expected,$this->dimensions($this->save($driver)));
    }
    public static function resizeCases(): array
    {
        $cases=[];
        foreach(['gd','imagick'] as $driver) {
            foreach([[6,null,true,false,[6,4]],[null,4,true,false,[6,4]],['50%',null,true,false,[6,4]],[null,'50%',true,false,[6,4]],[6,6,true,false,[6,4]],[6,6,true,true,[6,6]],[6,2,false,false,[6,2]],[12,2,true,false,[3,2]]] as $case) { $cases[]=array_merge([$driver],$case); }
        }
        return $cases;
    }
    #[DataProvider('cropCases')]
    public function testCropConvertsPercentagesNegativeAndDefaultCoordinates(string $name,array $coordinates,array $expected): void
    {
        $driver=$this->driver($name);
        $driver->crop(...$coordinates);
        self::assertSame($expected,$this->dimensions($this->save($driver)));
    }
    public static function cropCases(): array
    {
        $cases=[]; foreach(['gd','imagick'] as $name) { foreach([[[2,2,10,6],[8,4]],[['25%','25%','75%','75%'],[6,4]],[[2,null,null,null],[8,4]]] as $case) { $cases[]=array_merge([$name],$case); } } return $cases;
    }
    #[DataProvider('drivers')]
    public function testCropResizeAndRotationDimensions(string $name): void
    {
        $driver=$this->driver($name);
        $driver->crop_resize(4);
        self::assertSame([4,4],$this->dimensions($this->save($driver)));
        $driver=$this->driver($name);
        $driver->crop_resize(8,2)->rotate(-90);
        self::assertSame([2,8],$this->dimensions($this->save($driver)));
    }
    #[DataProvider('flipCases')]
    public function testFlipMovesCornerPixels(string $name,string $direction,array $position): void
    {
        $driver=$this->driver($name);
        $driver->flip($direction);
        $pixel=$this->pixel($this->save($driver),$position[0],$position[1]);
        self::assertSame([255,255,255],[$pixel['red'],$pixel['green'],$pixel['blue']]);
    }
    public static function flipCases(): array
    {
        $cases=[]; foreach(['gd','imagick'] as $name) { foreach([['horizontal',[11,0]],['vertical',[0,7]],['both',[11,7]],['invalid',[0,0]]] as $case) { $cases[]=array_merge([$name],$case); } } return $cases;
    }
    #[DataProvider('drivers')]
    public function testWatermarkBorderAndGrayscaleChangePixels(string $name): void
    {
        $driver=$this->driver($name,['watermark_alpha'=>100]);
        $driver->watermark($this->watermark,'top left',0);
        $pixel=$this->pixel($this->save($driver),0,0);
        self::assertSame([0,255,0],[$pixel['red'],$pixel['green'],$pixel['blue']]);
        $driver=$this->driver($name);
        $driver->border(1,'#00ff00');
        $file=$this->save($driver);
        self::assertSame([14,10],$this->dimensions($file));
        $pixel=$this->pixel($file,0,0);
        self::assertSame([0,255,0],[$pixel['red'],$pixel['green'],$pixel['blue']]);
        $driver=$this->driver($name);
        $driver->grayscale();
        $pixel=$this->pixel($this->save($driver),2,2);
        self::assertSame($pixel['red'],$pixel['green']);
        self::assertSame($pixel['red'],$pixel['blue']);
    }
    #[DataProvider('drivers')]
    public function testRoundedCornersBecomeTransparent(string $name): void
    {
        $image=imagecreatetruecolor(40,40);
        imagefill($image,0,0,imagecolorallocate($image,255,0,0));
        imagepng($image,$this->source);
        $driver=$this->driver($name);
        $driver->rounded(8);
        $file=$this->save($driver);
        self::assertGreaterThan(0,$this->pixel($file,0,0)['alpha']);
        self::assertSame(0,$this->pixel($file,20,20)['alpha']);
    }
    public function testImagickCanRoundOnlySelectedCorners(): void
    {
        $image=imagecreatetruecolor(40,40);
        imagefill($image,0,0,imagecolorallocate($image,255,0,0));
        imagepng($image,$this->source);
        $driver=$this->driver('imagick');
        $driver->rounded(8,'tl');
        $file=$this->save($driver);
        self::assertGreaterThan(0,$this->pixel($file,0,0)['alpha']);
        self::assertSame(0,$this->pixel($file,39,0)['alpha']);
    }
    #[DataProvider('drivers')]
    public function testMaskWhitePreservesSourceAndBlackMakesItTransparent(string $name): void
    {
        $mask=FUEL_TEST_TMP.'tmp/image-mask-'.bin2hex(random_bytes(6)).'.png';
        $resource=imagecreatetruecolor(12,8);
        imagefill($resource,0,0,imagecolorallocate($resource,0,0,0));
        imagesetpixel($resource,2,2,imagecolorallocate($resource,255,255,255));
        imagesetpixel($resource,3,2,imagecolorallocate($resource,128,128,128));
        imagepng($resource,$mask);
        $driver=$this->driver($name);
        $driver->mask($mask);
        $file=$this->save($driver);
        $pixel=$this->pixel($file,2,2);
        self::assertSame([255,0,0],[$pixel['red'],$pixel['green'],$pixel['blue']]);
        self::assertGreaterThan(100,$this->pixel($file,1,1)['alpha']);
        self::assertGreaterThan(0,$this->pixel($file,3,2)['alpha']);
        self::assertLessThan(127,$this->pixel($file,3,2)['alpha']);
    }
    #[DataProvider('formats')]
    public function testSaveAndOutputUseRequestedEncoding(string $name,string $format,string $mime): void
    {
        $driver=$this->driver($name);
        $file=$this->save($driver,$format);
        self::assertSame($mime,getimagesize($file)['mime']);
        $before=ob_get_level();
        ob_start();
        try { $driver->output($format); $bytes=ob_get_contents(); }
        finally { while(ob_get_level()>$before) { ob_end_clean(); } }
        self::assertSame($mime,getimagesizefromstring($bytes)['mime']);
        self::assertSame([12,8],array_slice(getimagesizefromstring($bytes),0,2));
    }
    public static function formats(): array
    {
        $cases=[]; foreach(['gd','imagick'] as $driver) { foreach(['png'=>'image/png','jpg'=>'image/jpeg','gif'=>'image/gif','webp'=>'image/webp'] as $format=>$mime) { $cases[]=[$driver,$format,$mime]; } } return $cases;
    }
    #[DataProvider('drivers')]
    public function testNonPersistentSavesReloadOriginalAndSavePaKeepsOriginalDirectory(string $name): void
    {
        $driver=$this->driver($name,['persistence'=>false]);
        $driver->resize(6,4);
        self::assertSame([6,4],$this->dimensions($this->save($driver)));
        self::assertSame([12,8],array_values((array)$driver->sizes()));
        $driver->save_pa('before-','-after','png',0600);
        $file=dirname($this->source).'/before-'.pathinfo($this->source,PATHINFO_FILENAME).'-after.png';
        self::assertFileExists($file);
        self::assertSame(0600,fileperms($file)&0777);
    }
    #[DataProvider('watermarkPositions')]
    public function testWatermarkPositionsAndPadding(string $name,string $position,$padding,array $pixelPosition): void
    {
        $driver=$this->driver($name,['watermark_alpha'=>100]);
        $driver->watermark($this->watermark,$position,$padding);
        $pixel=$this->pixel($this->save($driver),...$pixelPosition);
        self::assertSame([0,255,0],[$pixel['red'],$pixel['green'],$pixel['blue']]);
    }
    public static function watermarkPositions(): array
    {
        $cases=[]; foreach(['gd','imagick'] as $driver) { foreach([['bottom right',1,[9,5]],['center center',[0,0],[5,3]],['middle middle',0,[5,3]],['2 3',0,[3,2]],['top left',[1,2],[1,2]]] as $case) { $cases[]=array_merge([$driver],$case); } } return $cases;
    }
    public function testGdLoadsDetachedDataAndForcedExtensionAndResourceMasks(): void
    {
        $driver=$this->driver('gd');
        $copy=FUEL_TEST_TMP.'tmp/image-forced.dat';
        copy($this->source,$copy);
        $resource=$driver->load($copy,true,'png');
        self::assertInstanceOf(\GdImage::class,$resource);
        self::assertSame(['width'=>12,'height'=>8],(array)$driver->sizes($resource));
        $driver->mask($resource)->run_queue();
        self::assertSame([12,8],array_values((array)$driver->sizes()));
    }
    #[DataProvider('invalidOperations')]
    public function testInvalidImageOperationsReportExplicitErrors(string $operation,string $exception): void
    {
        $driver=$this->driver('gd');
        $this->expectException($exception);
        switch($operation) {
            case 'load missing': $driver->load(FUEL_TEST_TMP.'tmp/missing.png'); break;
            case 'load unsupported': $file=FUEL_TEST_TMP.'tmp/image-text.txt'; file_put_contents($file,'text'); $driver->load($file); break;
            case 'save missing directory': $driver->save(FUEL_TEST_TMP.'tmp/missing/output.png'); break;
            case 'resize missing dimensions': $driver->resize(null,null)->run_queue(); break;
            case 'unsupported output': $driver->output('unsupported'); break;
            case 'unknown driver': \Image::forge(['driver'=>'unknown']); break;
            case 'abstract driver': \Image::forge(['driver'=>'Driver']); break;
            case 'change driver array': $driver->config(['driver'=>'imagick']); break;
            case 'change driver string': $driver->config('driver','imagick'); break;
            case 'missing watermark': $driver->watermark(FUEL_TEST_TMP.'tmp/missing.png','top left')->run_queue(); break;
        }
    }
    public static function invalidOperations(): array
    {
        return [['load missing',\OutOfBoundsException::class],['load unsupported',\RuntimeException::class],['save missing directory',\OutOfBoundsException::class],['resize missing dimensions',\InvalidArgumentException::class],['unsupported output',\FuelException::class],['unknown driver',\FuelException::class],['abstract driver',\FuelException::class],['change driver array',\RuntimeException::class],['change driver string',\RuntimeException::class],['missing watermark',\InvalidArgumentException::class]];
    }    private function cliDirectory(bool $exe=false): string
    {
        $directory=FUEL_TEST_TMP.'tmp/image-cli-'.bin2hex(random_bytes(6)).'/';
        mkdir($directory,0700,true);
        $body=file_get_contents(__DIR__.'/fixtures/image_cli_lifecycle_boundary.php');
        foreach(['convert','composite','identify'] as $program) {
            $file=$directory.$program.($exe?'.exe':'');
            file_put_contents($file,'#!'.PHP_BINARY."\n".$body);
            chmod($file,0700);
        }
        return $directory;
    }
    private function cliCommands(string $directory): string
    {
        return implode("\n",array_map(static fn($line)=>implode(' ',json_decode($line,true)[1]),file($directory.'commands.jsonl',FILE_IGNORE_NEW_LINES)));
    }
    public function testImagemagickCommandLifecycleBuildsTransformsAndKeepsRealImageFiles(): void
    {
        $directory=$this->cliDirectory();
        $driver=$this->driver('imagemagick',['imagemagick_dir'=>$directory]);
        self::assertSame([12,8],array_map('intval',array_values((array)$driver->sizes())));
        self::assertSame([12,8],array_map('intval',array_values((array)$driver->sizes())));
        self::assertSame([2,2],array_map('intval',array_values((array)$driver->sizes($this->watermark))));
        self::assertSame([12,8],array_map('intval',array_values((array)$driver->sizes(null,false))));
        $driver->crop(1,1,11,7)->resize(6,4)->rotate(90)->flip('vertical')->flip('horizontal')->flip('both')->flip('invalid')->watermark($this->watermark,'bottom right',1)->border(1,'#f00')->mask($this->watermark)->rounded(2,'tl br')->grayscale();
        $file=$this->save($driver);
        self::assertSame([12,8],$this->dimensions($file),'The command boundary preserves the source while recording commands.');
        $commands=$this->cliCommands($directory);
        foreach(['-crop 10x6+1+1','-resize 6x4!','ScaleRotateTranslate 90','-flip','-flop','-dissolve 75%','-border 1x1','copy-opacity','CopyOpacity','-colorspace Gray'] as $fragment) { self::assertStringContainsString($fragment,$commands); }
        $driver->config(['bgcolor'=>'#fff','quality'=>60]);
        $this->save($driver,'jpg');
        $commands=$this->cliCommands($directory);
        self::assertStringContainsString('-quality 60%',$commands);
        self::assertStringContainsString('canvas:rgba(255, 255, 255, 1)',$commands);
        $driver->config('bgcolor',null);
        $before=ob_get_level();
        ob_start();
        try { $driver->output('png'); $bytes=ob_get_contents(); }
        finally { while(ob_get_level()>$before) { ob_end_clean(); } }
        self::assertSame([12,8],array_slice(getimagesizefromstring($bytes),0,2));
        ob_start();
        try { $driver->output('jpg'); $bytes=ob_get_contents(); }
        finally { while(ob_get_level()>$before) { ob_end_clean(); } }
        self::assertSame([12,8],array_slice(getimagesizefromstring($bytes),0,2));
        ob_start();
        try { $driver->output('gif'); $bytes=ob_get_contents(); }
        finally { while(ob_get_level()>$before) { ob_end_clean(); } }
        self::assertSame([12,8],array_slice(getimagesizefromstring($bytes),0,2));
        $driver->config('persistence',false)->save($file);
        self::assertSame($driver,$driver->reload());
        $temporary=(new \ReflectionProperty($driver,'image_temp'))->getValue($driver);
        self::assertFileExists($temporary);
        unset($driver);
        self::assertFileDoesNotExist($temporary);
    }
    public function testImagemagickExeFallbackAndOutputReload(): void
    {
        $directory=$this->cliDirectory(true);
        $driver=$this->driver('imagemagick',['imagemagick_dir'=>$directory,'persistence'=>false]);
        $before=ob_get_level(); ob_start();
        try { $driver->output('png'); $bytes=ob_get_contents(); }
        finally { while(ob_get_level()>$before) { ob_end_clean(); } }
        self::assertSame([12,8],array_slice(getimagesizefromstring($bytes),0,2));
        self::assertStringContainsString('image-source-',$this->cliCommands($directory));
    }
    #[DataProvider('cliErrors')]
    public function testImagemagickReportsMissingDirectoriesProgramsAndFailedCommands(string $mode,string $exception): void
    {
        $directory=$this->cliDirectory();
        $settings=['driver'=>'imagemagick','imagemagick_dir'=>$directory,'temp_dir'=>FUEL_TEST_TMP.'tmp/'];
        if($mode==='temp') { $settings['temp_dir']=FUEL_TEST_TMP.'tmp/missing/'; }
        if($mode==='program') { unlink($directory.'convert'); }
        if($mode==='exit') { file_put_contents($directory.'convert',"#!/bin/sh\nexit 7\n"); chmod($directory.'convert',0700); }
        $this->expectException($exception);
        \Image::forge($settings,$this->source);
    }
    public static function cliErrors(): array { return [['temp',\RuntimeException::class],['program',\RuntimeException::class],['exit',\FuelException::class]]; }
    public function testImagemagickInvalidWatermarkHasExplicitFailure(): void
    {
        $driver=$this->driver('imagemagick',['imagemagick_dir'=>$this->cliDirectory()]);
        $this->expectException(\InvalidArgumentException::class);
        $driver->watermark(FUEL_TEST_TMP.'tmp/absent.png','top left')->run_queue();
    }
    public function testStaticImageFacadePreservesQueuedTransformAndSaveContracts(): void
    {
        $instance=new \ReflectionProperty(\Image::class,'_instance');
        $configuration=new \ReflectionProperty(\Image::class,'_config');
        $previous=$instance->getValue(); $previousConfiguration=$configuration->getValue();
        $instance->setValue(null,null); $configuration->setValue(null,[]);
        try {
            \Image::config('driver','gd');
            \Image::config(['persistence'=>true,'quality'=>80]);
            self::assertInstanceOf(\Fuel\Core\Image_Gd::class,\Image::load($this->source));
            self::assertSame('png',\Image::extension());
            self::assertSame([12,8],array_values((array)\Image::sizes()));
            \Image::crop(0,0,12,8); \Image::resize(6,4); \Image::crop_resize(4,4); \Image::rotate(90); \Image::flip('both');
            \Image::watermark($this->watermark,'top left',0); \Image::border(1,'#fff'); \Image::rounded(1); \Image::grayscale();
            $file=FUEL_TEST_TMP.'tmp/image-static.png';
            \Image::save($file);
            self::assertSame([6,6],$this->dimensions($file));
            \Image::reload();
            self::assertSame([12,8],array_values((array)\Image::sizes()));
            \Image::save_pa('static-',null);
            self::assertFileExists(dirname($this->source).'/static-'.basename($this->source));
            $before=ob_get_level(); ob_start();
            try { \Image::output('png'); $bytes=ob_get_contents(); }
            finally { while(ob_get_level()>$before) { ob_end_clean(); } }
            self::assertSame('image/png',getimagesizefromstring($bytes)['mime']);
            \Image::mask($this->watermark);
            \Image::load($this->source);
        } finally { $instance->setValue(null,$previous); $configuration->setValue(null,$previousConfiguration); }
    }    public function testImagickHonorsConfiguredJpegCompressionQuality(): void
    {
        $driver=$this->driver('imagick',['quality'=>40]);
        $file=$this->save($driver,'jpg');
        $image=new \Imagick($file);
        self::assertSame(40,$image->getImageCompressionQuality());
    }
    public function testImagickBackgroundColorAndSelectiveOppositeCorner(): void
    {
        $image=imagecreatetruecolor(40,40);
        imagefill($image,0,0,imagecolorallocate($image,255,0,0));
        imagepng($image,$this->source);
        $driver=$this->driver('imagick');
        $driver->rounded(8,'tr');
        $file=$this->save($driver);
        self::assertSame(0,$this->pixel($file,0,0)['alpha']);
        self::assertGreaterThan(0,$this->pixel($file,39,0)['alpha']);
        $driver->config('bgcolor','#0f0')->border(1);
        $file=$this->save($driver);
        self::assertSame([42,42],$this->dimensions($file));
        $pixel=$this->pixel($file,0,0);
        self::assertSame([0,255,0],[$pixel['red'],$pixel['green'],$pixel['blue']]);
    }
    public function testGdClipsOversizedWatermarksAndMasks(): void
    {
        $large=FUEL_TEST_TMP.'tmp/image-large-'.bin2hex(random_bytes(6)).'.png';
        $image=imagecreatetruecolor(16,12);
        imagefill($image,0,0,imagecolorallocate($image,0,255,0));
        imagepng($image,$large);
        $driver=$this->driver('gd',['watermark_alpha'=>100]);
        $driver->watermark($large,'bottom right',0);
        $pixel=$this->pixel($this->save($driver),0,0);
        self::assertSame([0,255,0],[$pixel['red'],$pixel['green'],$pixel['blue']]);
        imagefill($image,0,0,imagecolorallocate($image,255,255,255));
        imagepng($image,$large);
        $driver=$this->driver('gd');
        $driver->mask($large);
        self::assertSame([12,8],$this->dimensions($this->save($driver)));
    }
    public function testSaveWithoutFilenameAndExtensionUsesLoadedFileInformation(): void
    {
        $driver=$this->driver('gd');
        $cwd=getcwd();
        chdir(dirname($this->source));
        try { $driver->save(); }
        finally { chdir($cwd); }
        self::assertSame([12,8],$this->dimensions($this->source));
        $file=FUEL_TEST_TMP.'tmp/image-no-extension-'.bin2hex(random_bytes(6));
        $driver->save($file);
        self::assertSame([12,8],$this->dimensions($file.'.png'));
        $before=ob_get_level(); ob_start();
        try { $driver->output(); $bytes=ob_get_contents(); }
        finally { while(ob_get_level()>$before) { ob_end_clean(); } }
        self::assertSame('image/png',getimagesizefromstring($bytes)['mime']);
    }
    public function testActualImagePresetAndDebugQueueLifecycle(): void
    {
        $driver=$this->driver('gd',['clear_queue'=>false,'presets'=>['thumb'=>['quality'=>40,'actions'=>[['resize','$1','$2']]]]]);
        $driver->preset('thumb',6,4)->run_queue(false);
        self::assertSame([6,4],array_values((array)$driver->sizes()));
        $driver->reload()->run_queue(true);
        self::assertSame([6,4],array_values((array)$driver->sizes()));
        $driver->config('debug',true);
        $before=ob_get_level(); ob_start();
        try { $driver->rotate(0)->run_queue(); $debug=ob_get_contents(); }
        finally { while(ob_get_level()>$before) { ob_end_clean(); } }
        self::assertStringContainsString('Queued',$debug);
        self::assertStringContainsString('Executing',$debug);
        $driver->config('debug',false);
        self::assertSame([6,4],array_values((array)$driver->sizes()));
    }
    public function testNonArrayDriverConfigurationUsesFrameworkDefaults(): void
    {
        $driver=new \Image_Gd(false);
        $driver->load($this->source);
        self::assertSame([12,8],$this->dimensions($this->save($driver)));
    }    #[DataProvider('orientations')]
    public function testImagickLoadsEmbeddedOrientationAndNormalizesDimensions(int $orientation,array $expected): void
    {
        $image=new \Imagick($this->source);
        $image->setImageFormat('TIFF');
        $image->setImageOrientation($orientation);
        $file=FUEL_TEST_TMP.'tmp/image-oriented-'.bin2hex(random_bytes(6)).'.tiff';
        $image->writeImage($file);
        $driver=$this->driver('imagick');
        $driver->load($file,false,'png');
        self::assertSame($expected,array_values((array)$driver->sizes()));
    }
    public static function orientations(): array { return [[3,[12,8]],[6,[8,12]],[8,[8,12]]]; }
    #[DataProvider('sourceFormats')]
    public function testGdLoadsRealSupportedFormatsAndMergesOpaqueWatermark(string $format): void
    {
        $image=imagecreatefrompng($this->source);
        $file=FUEL_TEST_TMP.'tmp/image-format-'.bin2hex(random_bytes(6)).'.'.$format;
        $function='image'.($format==='jpg'?'jpeg':$format);
        $function($image,$file);
        $driver=\Image::forge(['driver'=>'gd','persistence'=>true],$file);
        self::assertSame([12,8],array_values((array)$driver->sizes()));
        $driver->watermark($file,'top left',0);
        self::assertSame([12,8],$this->dimensions($this->save($driver)));
    }
    public static function sourceFormats(): array { return [['jpg'],['gif'],['webp']]; }
    public function testGdMaskPreservesAlreadyTransparentSourcePixels(): void
    {
        $source=imagecreatefrompng($this->source);
        imagealphablending($source,false);
        imagesavealpha($source,true);
        imagesetpixel($source,2,2,imagecolorallocatealpha($source,255,0,0,127));
        imagepng($source,$this->source);
        $mask=imagecreatetruecolor(12,8);
        imagefill($mask,0,0,imagecolorallocate($mask,128,128,128));
        $file=FUEL_TEST_TMP.'tmp/image-gray-mask.png'; imagepng($mask,$file);
        $driver=$this->driver('gd'); $driver->mask($file);
        self::assertSame(127,$this->pixel($this->save($driver),2,2)['alpha']);
    }    public function testNonPersistentGdOutputReloadsTheOriginalImage(): void
    {
        $driver=$this->driver('gd',['persistence'=>false]);
        $driver->resize(6,4);
        $before=ob_get_level(); ob_start();
        try { $driver->output('png'); $bytes=ob_get_contents(); }
        finally { while(ob_get_level()>$before) { ob_end_clean(); } }
        self::assertSame([6,4],array_slice(getimagesizefromstring($bytes),0,2));
        self::assertSame([12,8],array_values((array)$driver->sizes()));
    }
    public function testWatermarkInvalidPaddingFallsBackToZero(): void
    {
        $driver=$this->driver('gd',['watermark_alpha'=>100]);
        $driver->watermark($this->watermark,'top left','invalid');
        $pixel=$this->pixel($this->save($driver),0,0);
        self::assertSame([0,255,0],[$pixel['red'],$pixel['green'],$pixel['blue']]);
    }
    public function testGdReportsMissingOptionalDecoderOrLoadsWhenAvailable(): void
    {
        $image=imagecreatefrompng($this->source);
        $file=FUEL_TEST_TMP.'tmp/image-optional-decoder.webp';
        imagewebp($image,$file);
        $driver=$this->driver('gd');
        if(!function_exists('imagecreatefromwebp')) {
            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessage('imagecreatefromwebp() does not exist');
        }
        self::assertSame($driver,$driver->load($file));
    }
    public function testImagemagickReportsUnwritableTemporaryDirectory(): void
    {
        $directory=FUEL_TEST_TMP.'tmp/image-unwritable-'.bin2hex(random_bytes(6)).'/';
        mkdir($directory,0500,true);
        chmod($directory,0500);
        $warnings=[];
        set_error_handler(static function($severity,$message) use (&$warnings,$directory) {
            if($severity===E_WARNING && str_contains($message,$directory) && str_contains($message,'touch')) { $warnings[]=$message; return true; }
            return false;
        });
        try {
            try { $this->driver('imagemagick',['imagemagick_dir'=>$this->cliDirectory(),'temp_dir'=>$directory]); self::fail('A non-writable temporary directory must be rejected.'); }
            catch(\RuntimeException $exception) { self::assertSame('Could not write in the temp directory.',$exception->getMessage()); }
            self::assertCount(1,$warnings);
            self::assertStringContainsString('Permission denied',$warnings[0]);
        } finally { restore_error_handler(); chmod($directory,0700); }
    }    public function testSaveRecoversWhenStreamProviderDoesNotSupportTouch(): void
    {
        require_once __DIR__.'/fixtures/image_stream_lifecycle_boundary.php';
        stream_wrapper_register('imagelifecycle',ImageLifecycleStream::class);
        ImageLifecycleStream::$mode='touch';
        try {
            $driver=$this->driver('gd');
            $driver->save('imagelifecycle://root/image.png');
            self::assertSame('image/png',getimagesizefromstring(ImageLifecycleStream::$bytes)['mime']);
        } finally { stream_wrapper_unregister('imagelifecycle'); }
    }
    #[DataProvider('permissionFailures')]
    public function testSaveReportsStreamProviderPermissionFailures(string $mode): void
    {
        require_once __DIR__.'/fixtures/image_stream_lifecycle_boundary.php';
        stream_wrapper_register('imagelifecycle',ImageLifecycleStream::class);
        ImageLifecycleStream::$mode=$mode;
        try {
            $driver=$this->driver('gd');
            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessage('Could not set permissions on the file.');
            $driver->save('imagelifecycle://root/image.png',0600);
        } finally { stream_wrapper_unregister('imagelifecycle'); }
    }
    public static function permissionFailures(): array { return [['permission false'],['permission exception']]; }    #[DataProvider('capabilityScenarios')]
    public function testRealChildRuntimeHandlesMissingOptionalImageCapabilities(string $scenario,string $disabled,array $expected): void
    {
        $coverage=FUEL_TEST_TMP.'tmp/image-child-coverage-'.bin2hex(random_bytes(6));
        $active=CodeCoverage::instance()->isActive();
        $process=proc_open([PHP_BINARY,'-d','pcov.enabled=0','-d','display_errors=stderr',
            '-d','disable_functions='.$disabled,__DIR__.'/fixtures/image_capability_lifecycle_coverage.php',
            COREPATH,$coverage,$scenario,$active?'coverage':'plain'],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
        self::assertIsResource($process);
        $output=stream_get_contents($pipes[1]);
        $errors=stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        self::assertSame(0,proc_close($process),$errors);
        self::assertSame('',$errors,'Image capability fallback must not emit warnings or deprecations.');
        self::assertSame($expected,json_decode($output,true,512,JSON_THROW_ON_ERROR));
        if ($active) {
            try {
                $raw=unserialize(file_get_contents($coverage),['allowed_classes'=>false]);
                self::assertIsArray($raw);
                // Preserve the actual child hits, misses, source filter and
                // executable-line analysis; no synthetic coverage counts.
                CodeCoverage::instance()->codeCoverage()->append(
                    RawCodeCoverageData::fromLineCoverage($raw),self::class.'::'.__FUNCTION__.'#'.$scenario);
            } finally { unlink($coverage); }
        }
    }
    public static function capabilityScenarios(): array
    {
        return [
            ['no-bcmath','bcadd,bcsub,bcmul,bcdiv,bccomp,bcpow,bcmod,bcsqrt,bcscale',
                ['bcmath_available'=>false,'resize'=>[[6,4],[3,2]],'crop_resize'=>[[4,4],[8,2]]]],
            ['missing-decoder','imagecreatefromwebp',
                ['decoder_available'=>false,'exception'=>'RuntimeException','message'=>'Function imagecreatefromwebp() does not exist (Missing GD?)']],
        ];
    }}
