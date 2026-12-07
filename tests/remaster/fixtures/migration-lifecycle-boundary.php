<?php
namespace Fuel\Core;
function file_get_contents($filename, ...$arguments)
{
    if ($filename === ($GLOBALS['migration_lifecycle_read_failure'] ?? null)) return false;
    return \file_get_contents($filename, ...$arguments);
}
