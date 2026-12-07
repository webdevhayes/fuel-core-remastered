<?php
namespace Fuel\Core\Tests\Remaster;
// The optional SOAP engine boundary; Request_Soap's own construction, response
// handling, reset and error translation remain the actual production methods.
final class SoapLifecycleBoundary
{
    public array $calls=[];
    public bool $fail=false;
    public function __soapCall($function,$parameters,$options,$headers,&$outputHeaders)
    {
        $this->calls[]=[$function,$parameters,$options,$headers];
        if($this->fail) { throw new \SoapFault('Server','SOAP boundary failure'); }
        $outputHeaders=['content_type'=>'application/json','http_code'=>201,'X-Soap'=>'yes'];
        return '{"name":"Ada"}';
    }
    public function __getFunctions() { return ['string greet(string name)']; }
    public function __getTypes() { return ['struct Person { string name; }']; }
    public function __getLastRequest() { return '<request />'; }
    public function __getLastRequestHeaders() { return 'X-Request: yes'; }
    public function __getLastResponse() { return '<response />'; }
    public function __getLastResponseHeaders() { return 'X-Response: yes'; }
    public function __setCookie(...$arguments) { $this->calls[]=['cookie',$arguments]; }
    public function __setLocation($location) { $this->calls[]=['location',$location]; }
}
class HttpLifecycleCurlProbe extends \Request_Curl
{
    protected static $auto_detect_formats=['application/x-php-structure'=>'php'];
    public function encodePayload(array $input) { return parent::encode($input); }
}
