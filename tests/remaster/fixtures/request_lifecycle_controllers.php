<?php
class Controller_Request_Lifecycle extends \Controller
{
    public function action_show($value='default'){return new \Response('show:'.$value);}
    public function post_show(){return new \Response('posted');}
    public function action_required($one,$two){return new \Response($one.$two);}
    protected function action_private(){return new \Response('private');}
    public function action_invalid(){return 'invalid';}
}
abstract class Controller_Request_Abstract extends \Controller {}
class Controller_Request_Router extends \Controller
{
    public function router($action,$params){return new \Response($action.':'.implode(',',$params));}
}
class Controller_Request_Invalid extends \Controller {public function action_index(){return 'invalid';}public function after($response){return $response;}}
