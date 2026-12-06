<?php
namespace Fuel\Core;
function fwrite($stream,$data,...$arguments){if($stream===($GLOBALS['redis_lifecycle_write_failure']??null))return false;return \fwrite($stream,$data,...$arguments);}
