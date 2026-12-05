<?php
require __DIR__.'/bootstrap.php';
companion_load('orm');
companion_load('oil');
$output = fopen(APPPATH.'oil-output.log', 'w+');
$original = Cli::stdout($output);
$table = COMPANION_PREFIX.'generated';
$companionTables[] = COMPANION_PREFIX.'migration';
$companionTables[] = $table;

try
{
	$queries = DB::$query_count;
	Oil\Generate::migration(array('create_'.$table, 'label:varchar[120]'));
	$applicationFile = APPPATH.'migrations/001_create_'.$table.'.php';
	companion_check(is_file($applicationFile), 'Oil generates an application migration file');
	companion_check(str_contains(file_get_contents($applicationFile), 'namespace Fuel\\Migrations\\App\\DefaultApp;'), 'Generated app migration uses the component namespace');
	companion_same(false, class_exists('Fuel\\Core\\Migrate', false), 'Generating a migration does not initialize migration history');
	companion_same($queries, DB::$query_count, 'Generating a migration does not execute database queries');
	$namespaces = array('default' => Migrate_Namespace::for_component());
	Config::set('migrations.namespaces', array('module' => array('two' => 'Fixture\\ModuleTwo')));
	foreach (array('one', 'two') as $module)
	{
		Cli::set_option('module', $module);
		Oil\Generate::migration(array('create_'.$table, 'label:varchar[120]'));
		$file = APPPATH.'modules/'.$module.'/migrations/001_create_'.$table.'.php';
		$namespaces[$module] = Migrate_Namespace::for_component($module, 'module');
		companion_check(is_file($file), 'Oil generates migration in '.$module.' module path');
		companion_check(str_contains(file_get_contents($file), 'namespace '.$namespaces[$module].';'), 'Generated '.$module.' migration follows namespace policy');
	}
	companion_same(3, count(array_unique($namespaces)), 'Same migration filename can have distinct app/module classes');
	companion_same('Fixture\\ModuleTwo', $namespaces['two'], 'Configured namespace override is used by generator');
	Cli::set_option('module', null);
	Oil\Generate::task(array('generated', 'inspect'));
	companion_check(is_file(APPPATH.'tasks/generated.php'), 'Oil generates task class');
	ob_start();
	try
	{
		Oil\Command::init(array('oil', 'refine', 'generated:inspect'));
		$taskOutput = ob_get_contents();
	}
	finally
	{
		ob_end_clean();
	}
	companion_check(str_contains($taskOutput, 'Running task [Generated:Inspect]'), 'Oil command dispatch executes the generated task method');
	Cli::set_option('no-migration', true);
	Oil\Generate::model(array('generated_record', 'label:varchar[120]'));
	$modelFile = APPPATH.'classes/model/generated/record.php';
	companion_check(is_file($modelFile), 'Oil generates model class');
	companion_check(is_array(token_get_all(file_get_contents($modelFile), TOKEN_PARSE)), 'Generated model parses on the active PHP runtime');
	Cli::set_option('no-migration', null);
	// The same table is intentionally created/dropped one component at a time.
	// All three generated classes remain loaded in this process, exercising the
	// name collision that prevented independent component histories previously.
	foreach (array('default', 'one', 'two') as $component)
	{
		Cli::set_option('modules', $component === 'default' ? null : $component);
		Oil\Refine::run('migrate:up');
		companion_same(true, DBUtil::table_exists($table), 'Generated '.$component.' migration creates a real MariaDB table');
		$result = DB::insert($table)->set(array('label' => 'Synthetic generated row'))->execute('companion');
		companion_same(1, $result[1], 'Generated schema accepts data for '.$component);
		Oil\Refine::run('migrate:down');
		companion_same(false, DBUtil::table_exists($table), 'Generated '.$component.' migration rolls back');
		$class = $namespaces[$component].'\\'.ucfirst('create_'.$table);
		companion_same(true, class_exists($class, false), 'Generated '.$component.' class was executed');
	}
	Cli::stdout($original);
	companion_done(array('database' => 'MariaDB', 'components' => array('app', 'module one', 'module two override'), 'task' => 'generated inspect'));
}
finally
{
	Cli::stdout($original);
	fclose($output);
	companion_cleanup();
}
