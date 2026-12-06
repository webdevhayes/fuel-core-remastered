<?php
// Execute actual image operations in a separate PHP runtime whose optional
// native capabilities genuinely differ from the parent process.
error_reporting(E_ALL);
if ($argv[4] === 'coverage') {
    xdebug_start_code_coverage(XDEBUG_CC_UNUSED);
}
require $argv[1].'tests/remaster/bootstrap.php';
$source=FUEL_TEST_TMP.'tmp/capability-source.png';
$image=imagecreatetruecolor(12,8);
imagefill($image,0,0,imagecolorallocate($image,255,0,0));
imagepng($image,$source);
$config=['driver'=>'gd','persistence'=>true,'debug'=>false];
$scenario=$argv[3];
$result=[];
if ($scenario === 'no-bcmath') {
    $result['bcmath_available']=function_exists('bcdiv');
    foreach ([[6,6],[12,2]] as [$width,$height]) {
        $driver=Image::forge($config,$source);
        $driver->resize($width,$height)->run_queue();
        $result['resize'][]=array_values((array)$driver->sizes());
    }
    foreach ([[4,4],[8,2]] as [$width,$height]) {
        $driver=Image::forge($config,$source);
        $driver->crop_resize($width,$height)->run_queue();
        $result['crop_resize'][]=array_values((array)$driver->sizes());
    }
} elseif ($scenario === 'missing-decoder') {
    $result['decoder_available']=function_exists('imagecreatefromwebp');
    $webp=FUEL_TEST_TMP.'tmp/capability-source.webp';
    imagewebp($image,$webp);
    try {
        Image::forge($config,$webp);
        throw new LogicException('The disabled decoder must not be callable.');
    } catch (RuntimeException $error) {
        $result['exception']=get_class($error);
        $result['message']=$error->getMessage();
    }
} else {
    throw new InvalidArgumentException('Unknown image capability scenario.');
}
if ($argv[4] === 'coverage') {
    file_put_contents($argv[2],serialize(xdebug_get_code_coverage()));
    xdebug_stop_code_coverage();
}
echo json_encode($result,JSON_THROW_ON_ERROR);
