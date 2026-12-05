<?php
require __DIR__.'/bootstrap.php';
companion_load('email');
$mail = Email::forge(array('driver' => 'mail', 'newline' => "\r\n", 'wordwrap' => false))->from('sender@example.test')->to('recipient@example.test')->subject('Native capture fixture')->body('Synthetic local mail');
if (getenv('FUEL_COMPANION_MAIL_REJECT') === '1')
{
	companion_throws(EmailValidationFailedException::class, static fn() => $mail->return_path('sender@example.test -X/should-not-exist')->send(false), 'Native mail parameter injection is rejected before transport');
}
else
{
	companion_same(true, $mail->return_path('bounce+tag@example.test')->send(), 'Native mail reaches the local capture process');
}
companion_done();
