<?php
namespace Fuel\Core\Tests\Remaster;
use Fuel\Core\Inflector;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
final class InflectorCoverageTest extends TestCase
{
    public static function ordinals(): array {
        return [[0,'0th'],[1,'1st'],[2,'2nd'],[3,'3rd'],[4,'4th'],[11,'11th'],[12,'12th'],[13,'13th'],[21,'21st'],[22,'22nd'],[23,'23rd'],[111,'111th'],['word','word']];
    }
    #[DataProvider('ordinals')]
    public function testOrdinal(mixed $input,string $expected): void {
        self::assertSame($expected,Inflector::ordinalize($input));
    }
    public static function nouns(): array {
        return [['person','people'],['child','children'],['mouse','mice'],['box','boxes'],['query','queries'],['hive','hives'],['bus','buses'],['status','statuses'],['book','books'],['fish','fish'],['equipment','equipment'],['matrix','matrices']];
    }
    #[DataProvider('nouns')]
    public function testNouns(string $single,string $plural): void {
        self::assertSame($plural,Inflector::pluralize($single));
        self::assertSame($single,Inflector::singularize($plural));
        self::assertSame($single,Inflector::pluralize($single,1));
    }
    public function testClassNaming(): void {
        self::assertSame('UserProfile',Inflector::camelize('user_profile'));
        self::assertSame('http_server',Inflector::underscore('HTTPServer'));
        self::assertSame('Profile',Inflector::denamespace('\App\Model\Profile'));
        self::assertSame('App\Model\\',Inflector::get_namespace('\App\Model\Profile'));
        self::assertSame('',Inflector::get_namespace('Profile'));
        self::assertSame('Profile',Inflector::demodulize('admin::Profile'));
        self::assertSame('user_profiles',Inflector::tableize('App\Model_UserProfile'));
        self::assertSame('User_Profile',Inflector::classify('user_profiles'));
        self::assertSame('User_Profiles',Inflector::classify('user_profiles',false));
        self::assertSame('user_id',Inflector::foreign_key('App\Model_User'));
        self::assertSame('userid',Inflector::foreign_key('App\Model_User',false));
        self::assertSame('User Profile',Inflector::humanize('user_profile'));
        self::assertSame('user profile',Inflector::humanize('user-profile','-',false));
        self::assertFalse(Inflector::is_countable('FISH'));
        self::assertTrue(Inflector::is_countable('book'));
    }
    public function testFriendlyTitle(): void {
        self::assertSame('hello-world',Inflector::friendly_title('<b>Hello</b> &amp; World','-',true));
        self::assertSame('Hello_World',Inflector::friendly_title('Hello World','_'));
    }
}
