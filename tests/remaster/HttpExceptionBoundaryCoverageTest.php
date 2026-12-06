<?php
use PHPUnit\Framework\TestCase;
final class HttpExceptionBoundaryCoverageTest extends TestCase
{
    public function testForbiddenAndServerErrorExceptionsRenderTheirHtmlViews(): void
    {
        $config=Config::get('errors.problem_details');$root=FUEL_TEST_TMP.'http-exception-html/';mkdir($root.'views',0700,true);
        foreach([403,500] as $code)file_put_contents($root.'views/'.$code.'.php','Status '.$code.': <?= $message ?>');Finder::instance()->add_path($root,-1);
        try{Config::set('errors.problem_details.enabled',false);foreach([403=>HttpNoAccessException::class,500=>HttpServerErrorException::class] as $code=>$class){$response=(new $class('details'))->to_response();self::assertSame($code,$response->status);self::assertSame('Status '.$code.': details',(string)$response);}}
        finally{Config::set('errors.problem_details',$config);Finder::instance()->remove_path($root);}
    }
    #[\PHPUnit\Framework\Attributes\DataProvider('childModes')]
    public function testActualExceptionHandlingAndMissingMarkdownDependency(string $mode): void
    {
        $active=PHPUnit\Runner\CodeCoverage::instance()->isActive();$coverage=FUEL_TEST_TMP.'tmp/http-exception-'.bin2hex(random_bytes(5));
        $process=proc_open([PHP_BINARY,'-d','pcov.enabled=0',__DIR__.'/fixtures/http_exception_boundary.php',$mode,$coverage,$active?'coverage':'plain'],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
        self::assertIsResource($process);$output=stream_get_contents($pipes[1]);$errors=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$status=proc_close($process);
        self::assertSame($mode==='cli'?1:0,$status,$errors);
        if($mode==='cli'){self::assertStringContainsString('HTTP 400 Bad Request: request details',$output.$errors);}
        elseif($mode==='json'){self::assertSame('',$errors);self::assertSame(['type'=>'about:blank','title'=>'Forbidden','status'=>403],json_decode($output,true,512,JSON_THROW_ON_ERROR));}
        elseif($mode==='html'){self::assertSame('',$errors);self::assertSame('Bad request: request details',$output);}
        else{self::assertSame('',$errors);self::assertStringContainsString('Markdown composer library isn\'t installed',$output);}
        if($active){try{$raw=unserialize(file_get_contents($coverage),['allowed_classes'=>false]);self::assertIsArray($raw);PHPUnit\Runner\CodeCoverage::instance()->codeCoverage()->append(SebastianBergmann\CodeCoverage\Data\RawCodeCoverageData::fromLineCoverage($raw),self::class.'::'.__FUNCTION__.'#'.$mode);}finally{unlink($coverage);}}
    }
    public static function childModes(): array {return [['cli'],['json'],['html'],['markdown-missing']];}
    public function testBuiltinExceptionsCreateStatusSpecificProblemResponses(): void
    {
        $cli=Fuel::$is_cli;$config=Config::get('errors.problem_details');$server=$_SERVER;
        try{Fuel::$is_cli=false;Config::set('errors.problem_details.enabled',true);$_SERVER['HTTP_ACCEPT']='application/problem+json';
            foreach([400=>HttpBadRequestException::class,403=>HttpNoAccessException::class,500=>HttpServerErrorException::class] as $status=>$class){$response=(new $class('private'))->to_response();self::assertSame($status,$response->status);self::assertSame($status,json_decode((string)$response,true)['status']);}
        }finally{Fuel::$is_cli=$cli;Config::set('errors.problem_details',$config);$_SERVER=$server;}
    }
}
