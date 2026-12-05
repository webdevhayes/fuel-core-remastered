<?php
/**
 * Explicit output encoders for new and progressively migrated templates.
 *
 * @package Fuel
 * @license MIT
 */

namespace Fuel\Core;

class Escaper
{
	/** @var \Laminas\Escaper\Escaper|null */
	protected static $encoder;

	/** @var string|null */
	protected static $encoding;

	protected static function encoder(?string $encoding): \Laminas\Escaper\Escaper
	{
		$encoding = strtolower($encoding ?? \Fuel::$encoding);
		if (static::$encoder === null or static::$encoding !== $encoding)
		{
			// Construct first so an invalid encoding cannot poison a cached encoder.
			$encoder = new \Laminas\Escaper\Escaper($encoding);
			static::$encoder = $encoder;
			static::$encoding = $encoding;
		}

		return static::$encoder;
	}

	/** Encode raw text for an HTML text node. */
	public static function html(string $value, ?string $encoding = null): string
	{
		return static::encoder($encoding)->escapeHtml($value);
	}

	/** Encode raw text for a quoted, non-executable HTML attribute value. */
	public static function html_attr(string $value, ?string $encoding = null): string
	{
		return static::encoder($encoding)->escapeHtmlAttr($value);
	}

	/** Encode the contents of a quoted JavaScript string, not an expression. */
	public static function js(string $value, ?string $encoding = null): string
	{
		return static::encoder($encoding)->escapeJs($value);
	}

	/** Encode a CSS value after validating the property's permitted values. */
	public static function css(string $value, ?string $encoding = null): string
	{
		return static::encoder($encoding)->escapeCss($value);
	}

	/** Encode one URL path/query component; this does not validate URL schemes. */
	public static function url(string $value, ?string $encoding = null): string
	{
		return static::encoder($encoding)->escapeUrl($value);
	}

	/**
	 * Serialize a complete JSON value for an inline script data value.
	 * Do not wrap the result in quotes or use it as an HTML attribute.
	 * Invalid UTF-8, recursion and unsupported values throw JsonException.
	 */
	public static function json(mixed $value): string
	{
		return json_encode($value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
	}
}
