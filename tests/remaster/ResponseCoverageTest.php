<?php
use PHPUnit\Framework\TestCase;
final class ResponseCoverageTest extends TestCase {
 public function testBodyAndStatus(): void {
  $r = \Fuel\Core\Response::forge('hello',201,['X-Test'=>'one']);
  self::assertSame(201,$r->status);
  self::assertSame('hello',$r->body());
  self::assertSame('hello',(string)$r);
  self::assertSame($r,$r->set_status(404));
  self::assertSame(404,$r->status);
  self::assertSame($r,$r->body(null));
  self::assertSame('',(string)$r);
  self::assertSame($r,$r->body(false));
  self::assertFalse($r->body());
 }
 public function testHeaderQueue(): void {
  $r = new \Fuel\Core\Response(null,200,['X-Test'=>'one']);
  self::assertSame('one',$r->get_header('X-Test'));
  self::assertNull($r->get_header('Missing'));
  self::assertSame($r,$r->set_header('X-Test','two'));
  self::assertSame($r,$r->set_headers(['X-Other'=>'three']));
  $r->set_header('Set-Cookie','a=1',false)->set_header('Set-Cookie','b=2',false);
  self::assertSame(['X-Test'=>'two','X-Other'=>'three',['Set-Cookie','a=1'],['Set-Cookie','b=2']],$r->get_header());
 }
 public function testSendWithoutHeaders(): void {
  $r = new \Fuel\Core\Response('payload');
  $this->expectOutputString('payload');
  $r->send();
  $r->body(null)->send();
 }
}
