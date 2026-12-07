<?php
namespace Fuel\Core;
final class AgentLifecycleBoundary
{
    public static array $options=[]; public static bool $legacyProtocol=false;
    public static bool $configure=true;
    public static bool $success=true;
    public static int $status=200;
    public static string $body='fixture browser database';
}
function curl_setopt_array($handle,$options){AgentLifecycleBoundary::$options=$options;return AgentLifecycleBoundary::$configure;}
function curl_exec($handle){$callback=AgentLifecycleBoundary::$options[CURLOPT_WRITEFUNCTION];$callback($handle,AgentLifecycleBoundary::$body);return AgentLifecycleBoundary::$success;}
function curl_getinfo($handle,$option){return AgentLifecycleBoundary::$status;}
function curl_errno($handle){return 7;}
function defined($name){return $name==='CURLOPT_PROTOCOLS_STR' && AgentLifecycleBoundary::$legacyProtocol ? false : \defined($name);}
