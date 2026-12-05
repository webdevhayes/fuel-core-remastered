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

class Database_PDO_Result extends \Database_Result
{
	/**
	 * @var bool Whether every row has been fetched from the native result.
	 */
	protected $_exhausted = false;

	/**
	 * @var bool Whether the result has been explicitly closed.
	 */
	protected $_closed = false;

	/**
	 * @var int|null First row retained by an explicit count() operation.
	 */
	protected $_buffer_start = null;

	/**
	 * @var mixed Current row before output sanitization.
	 */
	protected $_raw_row;

	/**
	 * Result destruction cleans up all open result sets.
	 *
	 * @return  void
	 */
	public function __destruct()
	{
		$this->close();
	}

	/**
	 * Release the native cursor, including unread rows, and any retained rows.
	 * Call this after stopping a streaming iteration early to reuse its connection.
	 *
	 * @return void
	 */
	public function close()
	{
		$this->_closed = true;
		$this->_row = $this->_raw_row = null;
		$this->_results = null;
		$this->_free_result();
	}

	/**
	 * Materialize the current row and all remaining rows into a cached result.
	 * Rows already passed by the iterator cannot be recovered.
	 *
	 *     $cachable = serialize($result->cached());
	 *
	 * @return Database_PDO_Cached
	 */
	public function cached()
	{
		if ($this->_closed and ! $this->_exhausted)
		{
			throw new \Database_Exception('Cannot materialize an unbuffered result closed before all rows were fetched.');
		}

		$rows = array();
		$this->_current_row === -1 and $this->next();

		while ($this->valid())
		{
			$rows[] = $this->_raw_row;
			$this->next();
		}

		$result = new \Database_PDO_Cached($rows, $this->_query, $this->_as_object);
		$this->_sanitization_enabled and $result->sanitize();

		return $result;
	}

	/**
	 * Consume the current row and all remaining rows, without rewinding a cursor.
	 * Use cached() before iteration when a repeatable result is required.
	 *
	 * @param string|null $key
	 * @param string|null $value
	 * @return array
	 */
	public function as_array($key = null, $value = null)
	{
		return $this->cached()->as_array($key, $value);
	}

	/**
	 * Count all rows. Counting before EOF explicitly buffers the current and
	 * remaining rows so subsequent iteration does not lose data. Earlier rows
	 * contribute to the count but cannot be rewound unless they were buffered.
	 *
	 * @return int
	 * @throws \Database_Exception If closed before the total became known.
	 */
	#[\ReturnTypeWillChange]
	public function count()/*: int*/
	{
		if ( ! $this->_exhausted)
		{
			if ($this->_closed)
			{
				throw new \Database_Exception('Cannot count an unbuffered result closed before all rows were fetched.');
			}

			$rows = array();
			$this->_buffer_start = max(0, $this->_current_row);

			if ($this->valid())
			{
				$rows[$this->_current_row] = $this->_raw_row;
			}

			while (($row = $this->_fetch_row()) !== null)
			{
				$rows[$this->_total_rows - 1] = $row;
			}

			$this->_results = $rows;
		}

		return $this->_total_rows;
	}

	/**************************
	 * Iterable methods
	 *************************/

	/** Fetch the first row lazily when applications inspect current() directly. */
	#[\ReturnTypeWillChange]
	public function current()/*: mixed*/
	{
		if ($this->_current_row === -1 and ! $this->_closed) $this->next();
		return $this->_row;
	}

	/**
	 * Implements [Iterator::next], fetching only the next row during streaming.
	 *
	 * @return  mixed
	 */
	#[\ReturnTypeWillChange]
	public function next()/*: void*/
	{
		if ($this->_closed)
		{
			return null;
		}

		if (is_array($this->_results))
		{
			$this->_current_row < $this->_total_rows and ++$this->_current_row;
			$this->_raw_row = isset($this->_results[$this->_current_row]) ? $this->_results[$this->_current_row] : null;
		}
		else
		{
			$this->_raw_row = $this->_fetch_row();
			$this->_current_row = $this->_raw_row === null ? $this->_total_rows : $this->_total_rows - 1;
		}

		$this->_row = $this->_raw_row;
		try
		{
			$this->_sanitizate();
		}
		catch (\Throwable $e)
		{
			$this->close();
			throw $e;
		}

		return $this->_row;
	}

	/**
	 * Start iteration, or rewind only when all earlier rows have been retained.
	 *
	 * @throws \Database_Exception If streaming has passed an unbuffered row.
	 */
	#[\ReturnTypeWillChange]
	public function rewind()/*: void*/
	{
		if ($this->_closed)
		{
			throw new \Database_Exception('Cannot rewind a closed database result.');
		}

		if ($this->_buffer_start === 0 and is_array($this->_results))
		{
			$this->_current_row = -1;
			$this->next();
		}
		elseif ($this->_current_row === -1)
		{
			$this->next();
		}
		elseif (($this->_current_row === 0 and $this->valid()) or ($this->_exhausted and $this->_total_rows === 0))
		{
			// Starting foreach after inspecting the first row must not skip it.
			return;
		}
		else
		{
			throw new \Database_Exception('Cannot rewind an unbuffered database result. Call cached() before iterating when earlier rows are needed.');
		}
	}

	/**
	 * The next fetched row determines validity; SELECT rowCount() is not portable; EOF determines the total.
	 *
	 * @return bool
	 */
	#[\ReturnTypeWillChange]
	public function valid()/*: bool*/
	{
		return ! $this->_closed and $this->_current_row >= 0 and $this->_row !== null;
	}

	/**
	 * Fetch one native row and release the cursor on EOF or a fetch failure.
	 *
	 * @return array|object|null
	 */
	protected function _fetch_row()
	{
		if ($this->_exhausted)
		{
			return null;
		}

		try
		{
			if ($this->_as_object === false)
			{
				$row = $this->_result->fetch(\PDO::FETCH_ASSOC);
			}
			elseif (is_string($this->_as_object))
			{
				$row = $this->_result->fetchObject($this->_as_object);
			}
			else
			{
				$row = $this->_result->fetchObject();
			}

			if ($row === false)
			{
				$code = $this->_result->errorCode();
				if ($code !== null and $code !== '00000')
				{
					throw new \Database_Exception('Failed to fetch a row from a PDO result: '.$code);
				}
				$row = null;
			}
		}
		catch (\Throwable $e)
		{
			$this->close();
			throw $e;
		}

		if ($row === null)
		{
			$this->_exhausted = true;
			$this->_free_result();
		}
		else
		{
			++$this->_total_rows;
		}

		return $row;
	}

	/**
	 * Free a native cursor once. EOF can release it while buffered rows remain.
	 */
	protected function _free_result()
	{
		if ($this->_result !== null)
		{
			$result = $this->_result;
			$this->_result = null;
			$result->closeCursor();
		}
	}

}
