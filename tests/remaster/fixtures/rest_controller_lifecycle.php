<?php
namespace Fuel\Core\Tests\Remaster;

class RestLifecycleController extends \Controller_Rest
{
    public $authorization=true;
    public function configure(array $configuration): void { foreach($configuration as $key=>$value) { $this->$key=$value; } }
    public function renderData($data,$status=null) { return parent::response($data,$status); }
    public function detectFormat() { return parent::_detect_format(); }
    public function detectLanguage() { return parent::_detect_lang(); }
    public function credentials($username,$password=null) { return parent::_check_login($username,$password); }
    public function basicAuth() { return parent::_prepare_basic_auth(); }
    public function digestAuth() { return parent::_prepare_digest_auth(); }
    public function challenge($nonce='') { return parent::_force_login($nonce); }
    public function status($status) { parent::http_status($status); }
    public function get_item($id='default') { return ['id'=>$id,'method'=>'GET']; }
    public function post_item($id='default') { return ['id'=>$id,'method'=>'POST']; }
    public function action_fallback() { return 'fallback'; }
    public function authorize() { return $this->authorization; }
}
class TemplateLifecycleController extends \Controller_Template {}
class HybridLifecycleController extends \Controller_Hybrid
{
    public function get_item() { return ['name'=>'Ada']; }
    public function action_page() { return 'page'; }
    public function setResponseBody($body): void { $this->response->body($body); }
}
