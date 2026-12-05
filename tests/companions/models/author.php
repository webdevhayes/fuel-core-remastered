<?php
class CompanionAuthor extends Orm\Model
{
	protected static $_connection = 'companion';
	protected static $_table_name = COMPANION_PREFIX.'authors';
	protected static $_properties = array('id', 'name');
	protected static $_has_many = array('posts' => array('model_to' => 'CompanionPost', 'key_from' => 'id', 'key_to' => 'author_id'));
}
