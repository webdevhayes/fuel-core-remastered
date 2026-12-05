<?php
require __DIR__.'/bootstrap.php';
companion_load('orm');

Autoloader::add_classes(array('CompanionAuthor' => __DIR__.'/models/author.php', 'CompanionPost' => __DIR__.'/models/post.php'));

try
{
	companion_table('authors', 'id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(200) NOT NULL');
	companion_table('posts', 'id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, author_id INT UNSIGNED NOT NULL, title VARCHAR(200) NOT NULL');
	$author = CompanionAuthor::forge(array('name' => 'Synthetic author'));
	companion_same(true, $author->save(), 'ORM inserts a record');
	companion_check((int) $author->id > 0, 'ORM populates generated primary key');
	foreach (array('First & <entry>', 'Second entry') as $title)
	{
		$post = CompanionPost::forge(array('author_id' => $author->id, 'title' => $title));
		companion_same(true, $post->save(), 'ORM inserts related record');
	}
	$loaded = CompanionAuthor::query()->related('posts')->where('id', $author->id)->get_one();
	companion_same(2, count($loaded->posts), 'Eager has-many relation returns both children');
	$loadedPost = CompanionPost::query()->related('author')->where('title', 'First & <entry>')->get_one();
	companion_same('Synthetic author', $loadedPost->author->name, 'Eager belongs-to relation returns parent');
	$loadedPost->title = 'Updated safely: \' OR 1=1 --';
	companion_same(true, $loadedPost->save(), 'ORM updates record');
	companion_same(1, CompanionPost::query()->where('title', 'Updated safely: \' OR 1=1 --')->count(), 'ORM preserves data containing SQL punctuation');
	companion_same(2, CompanionPost::query()->count(), 'Update does not affect unrelated records');
	DB::start_transaction('companion');
	try
	{
		CompanionPost::forge(array('author_id' => $author->id, 'title' => 'Rolled back'))->save();
		companion_same(3, CompanionPost::query()->count(), 'Transaction reads its own insertion');
	}
	finally
	{
		DB::rollback_transaction('companion');
	}
	companion_same(2, CompanionPost::query()->count(), 'Rollback removes ORM insertion');
	DB::start_transaction('companion');
	CompanionPost::forge(array('author_id' => $author->id, 'title' => 'Committed'))->save();
	DB::commit_transaction('companion');
	companion_same(3, CompanionPost::query()->count(), 'Commit retains ORM insertion');
	companion_same($loadedPost, $loadedPost->delete(), 'ORM deletes record and returns the model');
	companion_same(2, CompanionPost::query()->count(), 'Deletion reaches the database');
	$version = DB::query('SELECT VERSION() AS version', DB::SELECT)->execute('companion')->get('version');
	companion_done(array('database' => $version, 'relations' => array('has_many', 'belongs_to'), 'transactions' => array('commit', 'rollback')));
}
finally
{
	companion_cleanup();
}
