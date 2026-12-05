<?php
/**
 * PostgreSQL PDO connection and catalog introspection.
 * @package Fuel
 * @license MIT
 * @copyright 2010-2026 Fuel Development Team
 */

namespace Fuel\Core;

class Database_PostgreSQL_Connection extends \Database_PDO_Connection
{
	protected function __construct($name, array $config)
	{
		if (empty($config['identifier']))
		{
			$config['identifier'] = '"';
		}
		if ($config['identifier'] !== '"')
		{
			throw new \InvalidArgumentException('PostgreSQL connections require the double-quote identifier delimiter.');
		}
		$this->_schema = new \Database_PostgreSQL_Schema($name, $this);
		parent::__construct($name, $config);
	}

	public function list_tables($like = null)
	{
		$sql = "SELECT c.relname AS name FROM pg_catalog.pg_class c JOIN pg_catalog.pg_namespace n ON n.oid = c.relnamespace WHERE c.relkind IN ('r', 'p') AND pg_catalog.pg_table_is_visible(c.oid) AND n.nspname NOT IN ('pg_catalog', 'information_schema')";
		if (is_string($like))
		{
			$sql .= ' AND c.relname LIKE '.$this->quote($like);
		}
		return $this->query(\DB::SELECT, $sql.' ORDER BY c.relname', false)->as_array(null, 'name');
	}

	public function list_columns($table, $like = null)
	{
		$sql = 'SELECT a.attname AS name, pg_catalog.format_type(a.atttypid, a.atttypmod) AS sql_type, a.attnotnull::int AS not_null, a.attnum AS position, a.attidentity AS identity, pg_catalog.pg_get_expr(d.adbin, d.adrelid) AS default_value, EXISTS (SELECT 1 FROM pg_catalog.pg_index i WHERE i.indrelid = a.attrelid AND i.indisprimary AND a.attnum = ANY(i.indkey))::int AS primary_key '
			.'FROM pg_catalog.pg_attribute a LEFT JOIN pg_catalog.pg_attrdef d ON d.adrelid = a.attrelid AND d.adnum = a.attnum '
			.'WHERE a.attrelid = pg_catalog.to_regclass('.$this->quote($this->quote_table($table)).') AND a.attnum > 0 AND NOT a.attisdropped';
		if (is_string($like))
		{
			$sql .= ' AND a.attname LIKE '.$this->quote($like);
		}
		$columns = array();
		foreach ($this->query(\DB::SELECT, $sql.' ORDER BY a.attnum', false) as $row)
		{
			list($type, $length) = $this->_parse_type($row['sql_type']);
			$column = $this->datatype($type);
			$column += array(
				'name' => $row['name'], 'data_type' => $type,
				'default' => $row['default_value'], 'null' => ! (bool) $row['not_null'],
				'ordinal_position' => (int) $row['position'], 'key' => $row['primary_key'] ? 'PRI' : '',
				'extra' => $row['identity'] !== '' || str_starts_with($row['default_value'] ?? '', 'nextval(') ? 'auto_increment' : '',
				'comment' => '', 'privileges' => '',
			);
			if ($length !== null and $column['type'] === 'string')
			{
				$column['character_maximum_length'] = (int) $length;
			}
			$columns[$row['name']] = $column;
		}
		return $columns;
	}
}
