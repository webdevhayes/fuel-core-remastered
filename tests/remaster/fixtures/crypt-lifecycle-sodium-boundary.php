<?php
namespace Fuel\Core;
function extension_loaded($extension){if($extension==='sodium')return false;if($extension==='libsodium')return $GLOBALS['crypt_lifecycle_legacy_sodium']??true;return \extension_loaded($extension);}
namespace Sodium;
function memzero(&$value){$GLOBALS['crypt_lifecycle_legacy_calls']=($GLOBALS['crypt_lifecycle_legacy_calls']??0)+1;\sodium_memzero($value);}
