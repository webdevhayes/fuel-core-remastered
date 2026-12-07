<?php
namespace Fuel\Core\Tests\Remaster;
use Fuel\Core\Event;
use PHPUnit\Framework\TestCase;
final class EventDispatchCoverageTest extends TestCase
{
    private array $instances;
    protected function setUp(): void
    {
        $this->instances = (new \ReflectionProperty(Event::class,'instances'))->getValue();
    }
    protected function tearDown(): void
    {
        (new \ReflectionProperty(Event::class,'instances'))->setValue(null,$this->instances);
    }
    public function testInvalidRegistrationAndUnregistrationLeaveExistingCallbacksIntact(): void
    {
        $callback = static fn($data,$args) => $data.':'.implode(',',$args);
        $event = Event::forge();
        self::assertFalse($event->register());
        self::assertFalse($event->register(42,$callback));
        self::assertFalse($event->register('coverage-event','ImaginaryCoverageClass::missing'));
        self::assertTrue($event->register('coverage-event',$callback,true,'extra'));
        self::assertFalse($event->unregister('coverage-event',static fn()=>null));
        self::assertSame('payload:1,extra',$event->trigger('coverage-event','payload'));
        self::assertTrue($event->unregister('coverage-event',$callback));
        self::assertFalse($event->has_events('coverage-event'));
        self::assertSame([], $event->trigger('coverage-event','','array'));
    }
    public function testStaticFacadeRejectsUndefinedDispatchMethods(): void
    {
        $this->expectException(\BadMethodCallException::class);
        Event::missingCoverageDispatchMethod();
    }
    public function testNamedDispatcherMergesConfiguredAndRuntimeCallbacks(): void
    {
        $name = 'coverage-dispatch-'.bin2hex(random_bytes(4));
        \Config::set('event.'.$name,['configured'=>static fn($data)=>strtoupper($data)]);
        try {
            $dispatcher = Event::instance($name,['runtime'=>static fn($data)=>strtolower($data)]);
            self::assertSame('HELLO',$dispatcher->trigger('configured','Hello'));
            self::assertSame('hello',$dispatcher->trigger('runtime','Hello'));
            self::assertSame($dispatcher,Event::instance($name));
        } finally { \Config::delete('event.'.$name); }
    }
    public function testStaticFacadeForwardsRegistrationAndDispatch(): void
    {
        self::assertTrue(Event::register('coverage-static-event',static fn($data)=>strtoupper($data)));
        self::assertSame('PAYLOAD',Event::trigger('coverage-static-event','payload'));
        self::assertTrue(Event::unregister('coverage-static-event'));
    }}
