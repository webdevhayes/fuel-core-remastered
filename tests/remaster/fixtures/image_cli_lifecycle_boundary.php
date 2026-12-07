<?php
// Executable external-command boundary: preserve actual image files and expose
// each ImageMagick CLI argument for the adapter's command-contract assertions.
$program=pathinfo($argv[0],PATHINFO_FILENAME);
$arguments=array_slice($argv,1);
file_put_contents(__DIR__.'/commands.jsonl',json_encode([$program,$arguments])."\n",FILE_APPEND);
if($program==='identify') {
    $file=preg_replace('/\[0\]$/','',end($arguments));
    $size=getimagesize($file);
    echo $size[0].' '.$size[1];
    exit(0);
}
$files=[];
foreach($arguments as $argument) {
    $candidate=preg_replace('/\[0\]$/','',$argument);
    if(is_file($candidate)) { $files[]=$candidate; }
}
$output=end($arguments);
if($program==='composite') { exit(0); }
if(str_ends_with($output,':-')) {
    readfile($files[0]);
} elseif(count($files)>0 && $files[0]!==$output) {
    copy($files[0],$output);
}
