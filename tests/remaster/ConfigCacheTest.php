<?php

namespace Fuel\Core\Tests\Remaster;

use PHPUnit\Framework\TestCase;

final class ConfigCacheTest extends TestCase
{
	protected function setUp(): void { ConfigCacheProbe::reset(); }

	public function testRootAndParentReplacementInvalidateCachedDescendants(): void
	{
		ConfigCacheProbe::set('settings', array('branch' => array('value' => 'old', 'removed' => 'old')));
		self::assertSame('old', ConfigCacheProbe::get('settings.branch.value'));
		ConfigCacheProbe::get('settings.branch');
		ConfigCacheProbe::get('settings.branch.removed');
		ConfigCacheProbe::set('settings', array('branch' => array('value' => 'new')));
		self::assertSame('new', ConfigCacheProbe::get('settings.branch.value'));
		self::assertSame(array('value' => 'new'), ConfigCacheProbe::get('settings.branch'));
		self::assertSame('missing', ConfigCacheProbe::get('settings.branch.removed', 'missing'));
		ConfigCacheProbe::set('settings.branch', array('value' => 'newer'));
		self::assertSame('newer', ConfigCacheProbe::get('settings.branch.value'));
	}

	public function testChildMutationInvalidatesCachedAncestorsButKeepsSiblings(): void
	{
		ConfigCacheProbe::set('settings', array('branch' => array('value' => 'old'), 'branch2' => array('value' => 'sibling')));
		ConfigCacheProbe::get('settings.branch');
		ConfigCacheProbe::get('settings.branch2.value');
		ConfigCacheProbe::set('settings.branch.value', 'new');
		self::assertSame(array('value' => 'new'), ConfigCacheProbe::get('settings.branch'));
		self::assertArrayHasKey('settings.branch2.value', ConfigCacheProbe::cached());
		self::assertSame('sibling', ConfigCacheProbe::get('settings.branch2.value'));
	}

	public function testDeletingParentAndChildInvalidatesBothDirectionsIncludingNull(): void
	{
		ConfigCacheProbe::set('settings', array('branch' => array('value' => null, 'sibling' => 'keep')));
		self::assertNull(ConfigCacheProbe::get('settings.branch.value', 'fallback'));
		ConfigCacheProbe::get('settings.branch');
		self::assertTrue(ConfigCacheProbe::delete('settings.branch.value'));
		self::assertSame('fallback', ConfigCacheProbe::get('settings.branch.value', 'fallback'));
		self::assertSame(array('sibling' => 'keep'), ConfigCacheProbe::get('settings.branch'));
		ConfigCacheProbe::get('settings.branch.sibling');
		self::assertTrue(ConfigCacheProbe::delete('settings.branch'));
		self::assertSame('fallback', ConfigCacheProbe::get('settings.branch.sibling', 'fallback'));
		self::assertSame('fallback', ConfigCacheProbe::get('settings.branch', 'fallback'));
	}

	public function testArrayDeletionRetainsDocumentedPerKeyResult(): void
	{
		ConfigCacheProbe::set('settings', array('a' => 1, 'b' => null, 'c' => 3));
		foreach (array('a', 'b', 'c') as $key) ConfigCacheProbe::get('settings.'.$key);
		self::assertSame(array('settings.a' => true, 'settings.b' => true, 'settings.missing' => false), ConfigCacheProbe::delete(array('settings.a', 'settings.b', 'settings.missing')));
		self::assertSame('missing', ConfigCacheProbe::get('settings.a', 'missing'));
		self::assertSame('missing', ConfigCacheProbe::get('settings.b', 'missing'));
		self::assertArrayHasKey('settings.c', ConfigCacheProbe::cached());
		self::assertFalse(ConfigCacheProbe::delete(null));
	}

	public function testNamedLoadDoesNotEvictSiblingWithSameTextPrefix(): void
	{
		ConfigCacheProbe::load(array('value' => 'old'), 'cache');
		ConfigCacheProbe::load(array('value' => 'sibling'), 'cache2');
		ConfigCacheProbe::get('cache.value'); ConfigCacheProbe::get('cache2.value');
		ConfigCacheProbe::load(array('value' => 'new'), 'cache', true);
		self::assertSame('new', ConfigCacheProbe::get('cache.value'));
		self::assertArrayHasKey('cache2.value', ConfigCacheProbe::cached());
	}

	public function testDottedGroupLoadRefreshesCachedParentWithoutLiteralShadow(): void
	{
		ConfigCacheProbe::set('groups', array('branch' => array('leaf' => array('old' => true), 'sibling' => 'keep')));
		ConfigCacheProbe::get('groups.branch'); ConfigCacheProbe::get('groups.branch.leaf.old');
		ConfigCacheProbe::load(array('new' => true), 'groups.branch.leaf', true);
		self::assertSame(array('new' => true), ConfigCacheProbe::get('groups.branch.leaf'));
		self::assertSame(array('leaf' => array('new' => true), 'sibling' => 'keep'), ConfigCacheProbe::get('groups.branch'));
		self::assertSame('missing', ConfigCacheProbe::get('groups.branch.leaf.old', 'missing'));
		self::assertArrayNotHasKey('groups.branch.leaf', ConfigCacheProbe::$items);
		ConfigCacheProbe::load(array('merged' => true), 'groups.branch.leaf');
		self::assertSame(array('new' => true, 'merged' => true), ConfigCacheProbe::get('groups.branch.leaf'));
	}

	public function testCachedNamedFileAndReloadUseTheSameDottedGroup(): void
	{
		$path = FUEL_TEST_TMP.'config-cache-'.bin2hex(random_bytes(5)).'.php';
		file_put_contents($path, '<?php return array("value" => "old");');
		self::assertSame(array('value' => 'old'), ConfigCacheProbe::load($path, 'group.child'));
		self::assertSame('old', ConfigCacheProbe::get('group.child.value'));
		self::assertSame(array('value' => 'old'), ConfigCacheProbe::load($path, 'group.child'));
		file_put_contents($path, '<?php return array("value" => "new");');
		self::assertSame(array('value' => 'new'), ConfigCacheProbe::load($path, 'group.child', true));
		self::assertSame('new', ConfigCacheProbe::get('group.child.value'));
	}

	public function testNullAndDeferredClosuresKeepTheirExistingReadSemantics(): void
	{
		$count = 0;
		$closure = static function () use (&$count) { return ++$count; };
		ConfigCacheProbe::set('settings', array('dynamic' => $closure, 'nullable' => null));
		self::assertSame(1, ConfigCacheProbe::get('settings.dynamic'));
		self::assertSame(2, ConfigCacheProbe::get('settings.dynamic'));
		self::assertNull(ConfigCacheProbe::get('settings.nullable', 'fallback'));
		ConfigCacheProbe::set('settings', array('dynamic' => static fn () => 'replacement', 'nullable' => 'changed'));
		self::assertSame('replacement', ConfigCacheProbe::get('settings.dynamic'));
		self::assertSame('changed', ConfigCacheProbe::get('settings.nullable'));
		ConfigCacheProbe::set('literal_closure', $closure);
		self::assertSame($closure, ConfigCacheProbe::get('literal_closure'));
	}

	public function testLiteralTopLevelDotKeysKeepPrecedenceOverNestedPaths(): void
	{
		ConfigCacheProbe::load(array('literal.path' => 'literal', 'literal' => array('path' => 'nested')));
		self::assertSame('literal', ConfigCacheProbe::get('literal.path'));
		ConfigCacheProbe::set('literal.path', 'nested changed');
		self::assertSame('literal', ConfigCacheProbe::get('literal.path'));
		self::assertSame('nested changed', ConfigCacheProbe::get('literal')['path']);
		self::assertTrue(ConfigCacheProbe::delete('literal.path'));
		self::assertSame('literal', ConfigCacheProbe::get('literal.path'));
	}

	public function testUnstoredLoadDoesNotMutateCurrentValues(): void
	{
		ConfigCacheProbe::set('settings', array('value' => 'old'));
		ConfigCacheProbe::get('settings.value');
		self::assertSame(array('value' => 'new'), ConfigCacheProbe::load(array('value' => 'new'), false));
		self::assertSame('old', ConfigCacheProbe::get('settings.value'));
		self::assertArrayHasKey('settings.value', ConfigCacheProbe::cached());
	}
}

final class ConfigCacheProbe extends \Fuel\Core\Config
{
	public static $items = array();
	public static $loaded_files = array();
	protected static $itemcache = array();
	public static function reset(): void { static::$items = static::$itemcache = static::$loaded_files = array(); }
	public static function cached(): array { return static::$itemcache; }
}
