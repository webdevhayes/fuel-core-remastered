<?php

return array(
	'base_url' => 'https://example.test/',
	'index_file' => false,
	'url_suffix' => '',
	'caching' => false,
	'profiling' => false,
	'log_threshold' => 0,
	'security' => array(
		'csrf_autoload' => false,
		'output_filter' => array('Security::htmlentities'),
	),
);
