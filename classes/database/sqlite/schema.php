<?php
/**
 * Fuel is a fast, lightweight, community driven PHP 5.4+ framework.
 *
 * @package    Fuel
 * @version    1.9-dev
 * @author     Fuel Development Team
 * @license    MIT License
 * @copyright  2010-2026 Fuel Development Team
 * @link       https://fuelphp.com
 */

namespace Fuel\Core;

class Database_SQLite_Schema extends \Database_Schema
{
	/** SQLite has no per-table engine/charset clauses. */
	public function create_table($table, $fields, $primary_keys = array(), $if_not_exists = true, $engine = false, $charset = null, $foreign_keys = array())
	{
		if ($engine !== false)
		{
			throw new \LogicException('SQLite tables do not have storage-engine options.');
		}
		$auto = array();
		foreach ($fields as $name => $attributes)
		{
			$attributes = array_change_key_case($attributes, CASE_UPPER);
			if ( ! empty($attributes['AUTO_INCREMENT']))
			{
				$auto[] = $name;
			}
		}
		if (count($auto) > 1 or ($auto and $primary_keys and array_values($primary_keys) !== $auto))
		{
			throw new \LogicException('SQLite AUTO_INCREMENT requires one INTEGER primary key.');
		}
		// AUTOINCREMENT must be attached to an inline INTEGER PRIMARY KEY.
		$auto and $primary_keys = array();
		return parent::create_table($table, $fields, $primary_keys, $if_not_exists, false, null, $foreign_keys);
	}

	protected function process_charset($charset = null, $is_default = false, $collation = null)
	{
		return '';
	}

	protected function process_fields($fields, $prefix = '')
	{
		$result = array();
		foreach ($fields as $field => $attributes)
		{
			$attr = array_change_key_case($attributes, CASE_UPPER);
			foreach (array_keys($attr) as $option)
			{
				if ( ! in_array($option, array('TYPE', 'CONSTRAINT', 'DEFAULT', 'NULL', 'AUTO_INCREMENT', 'PRIMARY_KEY', 'UNSIGNED', 'COLLATE'), true))
				{
					throw new \LogicException('SQLite field option '.$option.' is not supported by the portable schema API.');
				}
			}
			$type = strtoupper($attr['TYPE'] ?? '');
			if ( ! preg_match('/^[A-Z][A-Z ]*$/D', $type))
			{
				throw new \InvalidArgumentException('SQLite fields require an explicit type.');
			}
			$integer = in_array($type, array('INT', 'INTEGER', 'BIGINT', 'SMALLINT', 'TINYINT'), true);
			$auto = ! empty($attr['AUTO_INCREMENT']);
			if ($auto and ! $integer)
			{
				throw new \LogicException('SQLite AUTO_INCREMENT requires an INTEGER column.');
			}
			$sql = $prefix.$this->_connection->quote_identifier($field).' '.($auto ? 'INTEGER' : $type);
			if (isset($attr['CONSTRAINT']) and ! $integer)
			{
				if ( ! is_scalar($attr['CONSTRAINT']) or ! preg_match('/^[0-9]+(?:\s*,\s*[0-9]+)?$/D', (string) $attr['CONSTRAINT']))
				{
					throw new \InvalidArgumentException('Portable column sizes must be a length or precision,scale.');
				}
				$sql .= '('.$attr['CONSTRAINT'].')';
			}
			if ($auto)
			{
				$sql .= ' PRIMARY KEY AUTOINCREMENT';
			}
			elseif ( ! empty($attr['PRIMARY_KEY']))
			{
				$sql .= ' PRIMARY KEY';
			}
			$sql .= ! empty($attr['NULL']) ? ' NULL' : ' NOT NULL';
			if (array_key_exists('DEFAULT', $attr))
			{
				$sql .= ' DEFAULT '.$this->_connection->quote($attr['DEFAULT']);
			}
			if ( ! empty($attr['UNSIGNED']))
			{
				if ( ! $integer)
				{
					throw new \LogicException('Portable UNSIGNED constraints require an integer column.');
				}
				$sql .= ' CHECK ('.$this->_connection->quote_identifier($field).' >= 0)';
			}
			if (isset($attr['COLLATE']))
			{
				$sql .= ' COLLATE '.$this->_connection->quote_identifier($attr['COLLATE']);
			}
			$result[] = $sql;
		}
		return implode(",\n", $result);
	}

	public function table_exists($table)
	{
		return in_array($this->_connection->table_prefix($table), $this->_connection->list_tables(), true);
	}

	public function field_exists($table, $columns)
	{
		$existing = $this->_connection->list_columns($table);
		foreach ((array) $columns as $column)
		{
			if ( ! array_key_exists($column, $existing))
			{
				return false;
			}
		}
		return true;
	}

	public function rename_table($table, $new_table_name)
	{
		return $this->_connection->query(0, 'ALTER TABLE '.$this->_connection->quote_table($table).' RENAME TO '.$this->_connection->quote_identifier($this->_connection->table_prefix($new_table_name)), false);
	}

	/** Delete rows without resetting the AUTOINCREMENT high-water mark. */
	public function truncate_table($table)
	{
		return $this->_connection->query(\DB::DELETE, 'DELETE FROM '.$this->_connection->quote_table($table), false);
	}

	public function create_index($table, $index_columns, $index_name = '', $index = '')
	{
		if ( ! in_array(strtoupper($index), array('', 'UNIQUE'), true))
		{
			throw new \LogicException('SQLite schema indexes support only ordinary or UNIQUE indexes.');
		}
		return parent::create_index($table, $index_columns, $index_name, $index);
	}

	public function drop_index($table, $index_name)
	{
		if (strtoupper($index_name) === 'PRIMARY')
		{
			throw new \LogicException('SQLite primary keys cannot be dropped independently.');
		}
		return $this->_connection->query(0, 'DROP INDEX '.$this->_connection->quote_identifier($index_name), false);
	}

	/** Compile the complete change first, then apply it inside a savepoint. */
	public function alter_fields($type, $table, $fields)
	{
		$queries = array();
		$table = $this->_connection->quote_table($table);
		foreach ((array) $fields as $field => $attributes)
		{
			if ($type === 'DROP')
			{
				$queries[] = 'ALTER TABLE '.$table.' DROP COLUMN '.$this->_connection->quote_identifier($attributes);
			}
			elseif ($type === 'ADD')
			{
				$queries[] = 'ALTER TABLE '.$table.' ADD COLUMN '.$this->process_fields(array($field => $attributes));
			}
			elseif ($type === 'MODIFY' and count($attributes) === 1 and isset(array_change_key_case($attributes, CASE_UPPER)['NAME']))
			{
				$attributes = array_change_key_case($attributes, CASE_UPPER);
				$queries[] = 'ALTER TABLE '.$table.' RENAME COLUMN '.$this->_connection->quote_identifier($field).' TO '.$this->_connection->quote_identifier($attributes['NAME']);
			}
			else
			{
				throw new \LogicException('SQLite supports ADD, DROP and name-only MODIFY in the schema API. Other changes require an explicit table rebuild.');
			}
		}
		$this->_connection->start_transaction();
		try
		{
			foreach ($queries as $sql)
			{
				$this->_connection->query(0, $sql, false);
			}
			return $this->_connection->commit_transaction();
		}
		catch (\Throwable $e)
		{
			$this->_connection->rollback_transaction(false);
			throw $e;
		}
	}

	public function create_database($database, $charset = null, $if_not_exists = true)
	{
		throw new \LogicException('Create an SQLite database by opening its configured PDO DSN.');
	}

	public function drop_database($database)
	{
		throw new \LogicException('SQLite database file deletion is not a schema operation.');
	}

	public function add_foreign_key($table, $foreign_key)
	{
		throw new \LogicException('SQLite foreign keys must be declared when the table is created.');
	}

	public function drop_foreign_key($table, $fk_name)
	{
		throw new \LogicException('SQLite foreign key changes require an explicit table rebuild.');
	}

	public function table_maintenance($operation, $table)
	{
		throw new \LogicException('Use explicit SQLite maintenance SQL outside the portable schema API.');
	}

	/**
	 * Generic check if a given database exists.
	 *
	 * @throws  \Database_Exception
	 * @param   string  $table  Table name
	 * @return  bool
	 */
	public function database_exists($database)
	{
		$sql  = 'PRAGMA database_list;';

		try
		{
			$result = $this->_connection->query(\DB::SELECT, $sql, false);
			foreach ($result as $row)
			{
				if ($row['name'] == $database or strtolower($row['file']) == strtolower($database))
				{
					return true;
				}
			}
			return false;
		}
		catch (\Database_Exception $e)
		{
			// check if we have a DB connection at all
			if ( ! $this->_connection->has_connection())
			{
				// if no connection could be made, re throw the exception
				throw $e;
			}

			return false;
		}
	}
}
