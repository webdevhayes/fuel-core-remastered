<?php
namespace Fuel\Core {final class SmallLanguageOpcodeBoundary{public static array $calls=[];}function opcache_invalidate($file,$force){SmallLanguageOpcodeBoundary::$calls[]=['opcache',$file,$force];return \opcache_invalidate($file,$force);} }
namespace {function apc_compile_file($file){\Fuel\Core\SmallLanguageOpcodeBoundary::$calls[]=['apc',$file];return true;}}