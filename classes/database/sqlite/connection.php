<?php
/**
 * Fuel is a fast, lightweight, community driven PHP 5.4+ framework.
 *
 * @package    Fuel
 * @version    1.9-dev
 * @author     Fuel Development Team
 * @license    MIT License
 * @copyright  2010-2026 Fuel Development Team
 * @copyright  2008 - 2009 Kohana Team
 * @link       https://fuelphp.com
 */

namespace Fuel\Core;

class Database_SQLite_Connection extends \Database_PDO_Connection
{
	/**
	 * Stores the database configuration locally and name the instance.
	 *
	 * [!!] This method cannot be accessed directly, you must use [static::instance].
	 *
	 * @param string $name
	 * @param array  $config
	 */
	protected function __construct($name, array $config)
	{
		if (empty($config['identifier']))
		{
			$config['identifier'] = '"';
		}
		// SQLite schema processor
		$this->_schema = new \Database_SQLite_Schema($name, $this);

		// finish constructing the object
		parent::__construct($name, $config);
	}

	/**
	 * Create a new [Database_Query_Builder_Update].
	 *
	 *     // UPDATE users
	 *     $query = $db->update('users');
	 *
	 * @param   string  table to update
	 * @return  Database_Query_Builder_Update
	 */
	public function update($table = null)
	{
		$instance = new Database_SQLite_Builder_Update($table);
		return $instance->set_connection($this);
	}

	/**
	 * Create a new [Database_Query_Builder_Delete].
	 *
	 *     // DELETE FROM users
	 *     $query = $db->delete('users');
	 *
	 * @param   string  table to delete from
	 * @return  Database_Query_Builder_Delete
	 */
	public function delete($table = null)
	{
		$instance = new Database_SQLite_Builder_Delete($table);
		return $instance->set_connection($this);
	}

	/**
	 * List tables
	 *
	 * @param string $like
	 *
	 * @throws \FuelException
	 */
	public function list_tables($like = null)
	{
		$this->_connection or $this->connect();
		$query = "SELECT name FROM (SELECT name FROM sqlite_master WHERE type = 'table' UNION SELECT name FROM sqlite_temp_master WHERE type = 'table') WHERE name NOT GLOB 'sqlite_*' AND name NOT IN ('geometry_columns', 'spatial_ref_sys')";

		if (is_string($like))
		{
			$query .= ' AND name LIKE ' . $this->quote($like);
		}

		$query .= ' ORDER BY name';

		$q = $this->_connection->prepare($query);
		$q->execute();
		$result = $q->fetchAll();

		$tables = array();
		foreach ($result as $row)
		{
			$tables[] = reset($row);
		}

		return $tables;
	}

	/**
	 * List table columns
	 *
	 * @param   string  $table  table name
	 * @param   string  $like   column name pattern
	 * @return  array   array of column structure
	 */
	public function list_columns($table, $like = null)
	{
		$this->_connection or $this->connect();
		$query = 'SELECT * FROM pragma_table_info('.$this->quote($this->table_prefix($table)).')';
		if (is_string($like))
		{
			$query .= ' WHERE name LIKE '.$this->quote($like);
		}
		$query .= ' ORDER BY cid';
		$q = $this->_connection->prepare($query);
		$q->execute();
		$result = $q->fetchAll();

		// An INTEGER PRIMARY KEY is generated only when it aliases rowid.
		// Composite keys, WITHOUT ROWID and inline PRIMARY KEY DESC all have
		// a separate primary-key index. Ordinary rowid aliases do not.
		$index = $this->_connection->query('SELECT 1 FROM pragma_index_list('.$this->quote($this->table_prefix($table)).") WHERE origin = 'pk' LIMIT 1");
		$has_primary_index = $index->fetchColumn() !== false;
		$columns = array();
		foreach ($result as $row)
		{
			list($type, $length) = $this->_parse_type(strtolower($row['type']));
			$column = $this->datatype($type);
			$rowid_alias = $row['pk'] && $type === 'integer' && ! $has_primary_index;

			$column['name']             = $row['name'];
			$column['default']          = $row['dflt_value'];
			$column['data_type']        = $type;
			$column['null']             = ! (bool) $row['notnull'] && ! $rowid_alias;
			$column['ordinal_position'] = (int) $row['cid'] + 1;
			$column['comment']          = '';
			$column['extra']            = $rowid_alias ? 'auto_increment' : '';
			$column['key']              = $row['pk'] ? 'PRI' : '';
			$column['privileges']       = '';
			$length === null or $column['character_maximum_length'] = (int) $length;

			$columns[$row['name']] = $column;
		}

		return $columns;
	}

	/**
	 * Set the charset
	 *
	 * @param string $charset
	 */
	public function set_charset($charset)
	{
		// Make sure the database is connected
		$this->_connection or $this->connect();

		if ($charset)
		{
			$this->_connection->exec('PRAGMA encoding = ' . $this->quote($charset));
		}
	}
}
