<?php
require dirname(__DIR__).'/bootstrap.php';
Package::load('oil');
Oil\Command::init(['oil', 'refine', 'compatibility']);
