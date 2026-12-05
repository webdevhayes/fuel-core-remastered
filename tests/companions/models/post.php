<?php
class CompanionPost extends Orm\Model
{
	protected static $_connection = 'companion';
	protected static $_table_name = COMPANION_PREFIX.'posts';
	protected static $_properties = array('id', 'author_id', 'title');
	protected static $_belongs_to = array('author' => array('model_to' => 'CompanionAuthor', 'key_from' => 'author_id', 'key_to' => 'id'));
}
