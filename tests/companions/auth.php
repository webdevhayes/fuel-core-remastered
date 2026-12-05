<?php
require __DIR__.'/bootstrap.php';
companion_load('orm');
companion_load('auth');
$orm = getenv('FUEL_COMPANION_GROUP') === 'ormauth';

try
{
	$columns = 'id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, username VARCHAR(255) NOT NULL UNIQUE, password VARCHAR(255) NOT NULL, salt VARCHAR(32) NOT NULL, email VARCHAR(255) NOT NULL UNIQUE, last_login BIGINT NOT NULL DEFAULT 0, login_hash VARCHAR(255) NOT NULL DEFAULT \'\', created_at BIGINT NOT NULL DEFAULT 0, updated_at BIGINT NOT NULL DEFAULT 0';
	$columns .= $orm ? ', group_id INT UNSIGNED NULL, previous_login BIGINT NOT NULL DEFAULT 0, user_id INT NOT NULL DEFAULT 0' : ', `group` INT NOT NULL, profile_fields TEXT NOT NULL';
	$users = companion_table('users', $columns);
	if ($orm)
	{
		$groups = companion_table('users_groups', 'id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(255) NOT NULL, user_id INT NOT NULL DEFAULT 0, created_at BIGINT NOT NULL DEFAULT 0, updated_at BIGINT NOT NULL DEFAULT 0');
		companion_table('users_metadata', 'id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, parent_id INT UNSIGNED NOT NULL, `key` VARCHAR(255) NOT NULL, value TEXT NOT NULL, user_id INT NOT NULL DEFAULT 0, created_at BIGINT NOT NULL DEFAULT 0, updated_at BIGINT NOT NULL DEFAULT 0');
		companion_table('users_roles', 'id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(255) NOT NULL, filter CHAR(1) NOT NULL DEFAULT \'\', user_id INT NOT NULL DEFAULT 0, created_at BIGINT NOT NULL DEFAULT 0, updated_at BIGINT NOT NULL DEFAULT 0');
		DB::insert($groups)->set(array('id' => 1, 'name' => 'Synthetic members'))->execute('companion');
	}
	$auth = Auth::instance();
	companion_same(false, Auth::check(), 'Fresh synthetic session is not authenticated');
	$id = $auth->create_user('fixture_member', 'Initial-fixture-password', 'fixture@example.test', 1, array('display_name' => 'Synthetic member'));
	companion_check((int) $id > 0, 'Auth creates an account in the real database');
	$row = DB::select()->from($users)->where('id', $id)->execute('companion')->current();
	companion_check($row['password'] !== 'Initial-fixture-password' and strlen($row['salt']) === 16, 'Legacy password hash and random salt are stored');
	companion_throws(SimpleUserUpdateException::class, static fn() => $auth->create_user('fixture_member', 'Other-fixture-password', 'duplicate@example.test'), 'Duplicate username is rejected');
	companion_throws(SimpleUserUpdateException::class, static fn() => $auth->create_user('second_member', 'Other-fixture-password', 'fixture@example.test'), 'Duplicate email is rejected');
	companion_throws(SimpleUserUpdateException::class, static fn() => $auth->create_user('invalid_member', 'Other-fixture-password', 'invalid-address'), 'Invalid email is rejected');
	companion_same(false, $auth->validate_user('fixture_member', 'Wrong-fixture-password'), 'Wrong password does not validate');
	companion_check($auth->validate_user('fixture_member', 'Initial-fixture-password') !== false, 'Correct password validates');
	$anonymousToken = Security::fetch_token();
	$anonymousId = Session::instance()->key();
	companion_same(true, $auth->login('fixture_member', 'Initial-fixture-password'), 'Auth logs in an existing account');
	companion_check($anonymousId !== Session::instance()->key(), 'Login rotates the real session id');
	companion_same(false, Security::check_token($anonymousToken), 'Login invalidates the anonymous CSRF token');
	companion_same('fixture_member', Session::get('username'), 'Login stores authenticated username');
	companion_check(is_string(Session::get('login_hash')) and Session::get('login_hash') !== '', 'Login stores authentication proof');
	companion_throws(SimpleUserWrongPassword::class, static fn() => $auth->update_user(array('old_password' => 'Wrong-fixture-password', 'password' => 'Changed-fixture-password')), 'Password change requires old password');
	companion_same(true, $auth->update_user(array('old_password' => 'Initial-fixture-password', 'password' => 'Changed-fixture-password')), 'Password can be changed');
	companion_same(false, $auth->validate_user('fixture_member', 'Initial-fixture-password'), 'Old password stops validating');
	companion_check($auth->validate_user('fixture_member', 'Changed-fixture-password') !== false, 'Changed password validates');
	if ($orm)
	{
		$loaded = Model\Auth_User::query()->related('group')->related('metadata')->where('id', $id)->get_one();
		companion_same('Synthetic members', $loaded->group->name, 'Ormauth loads actual group relation');
		companion_same('Synthetic member', $loaded->display_name, 'Ormauth persists profile metadata through EAV relation');
	}
	$authenticatedToken = Security::fetch_token();
	$authenticatedId = Session::instance()->key();
	companion_same(true, $auth->logout(), 'Auth logs out');
	companion_same(null, Session::get('username'), 'Logout removes username');
	companion_same(null, Session::get('login_hash'), 'Logout removes authentication proof');
	companion_check($authenticatedId !== Session::instance()->key(), 'Session-mode logout rotates the real session id');
	companion_same(false, Security::check_token($authenticatedToken), 'Logout invalidates the authenticated CSRF token');
	companion_same(true, Security::check_token(Security::fetch_token()), 'Logged-out session can obtain a new valid token');
	companion_same(true, $auth->login('fixture_member', 'Changed-fixture-password'), 'Account can log in again after logout');
	// Legacy mode deliberately preserves the historical logout session behavior.
	Config::set('security.csrf_mode', 'legacy');
	$legacyId = Session::instance()->key();
	companion_same(true, $auth->logout(), 'Legacy logout remains successful');
	companion_same($legacyId, Session::instance()->key(), 'Legacy logout keeps its existing session id');
	Config::set('security.csrf_mode', 'session');
	Database_Connection::instance('companion')->caching(false);
	companion_same(false, $auth->validate_user('fixture_member', 'Wrong-fixture-password'), 'Uncached PDO still rejects the wrong password');
	companion_same(true, $auth->login('fixture_member', 'Changed-fixture-password'), 'Auth also logs in with uncached PDO results');
	$uncachedToken = Security::fetch_token();
	companion_same(true, $auth->logout(), 'Auth logs out after uncached PDO login');
	companion_same(false, Security::check_token($uncachedToken), 'Uncached PDO logout preserves the CSRF boundary');
	companion_done(array('driver' => $orm ? 'Ormauth' : 'Simpleauth', 'session' => 'file', 'password_scheme' => 'existing salted PBKDF2 (unchanged)'));
}
finally
{
	companion_cleanup();
}
