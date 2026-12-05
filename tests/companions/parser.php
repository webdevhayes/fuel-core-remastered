<?php
require __DIR__.'/bootstrap.php';
require getenv('FUEL_COMPANION_DEPS').'/vendor/autoload.php';
companion_load('parser');

file_put_contents(APPPATH.'views/fragment.twig', '<span>{{ value }}</span>');
file_put_contents(APPPATH.'views/page.twig', '<h1>{{ title }}</h1>{% include "fragment.twig" %}<p>{{ config("language") }}</p>');
$output = Parser\View::forge('page.twig', array('title' => '<script>alert("x")</script>', 'value' => 'Fish & chips'))->render();
companion_check(str_contains($output, '&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt;'), 'Twig HTML escaping protects a dangerous value');
companion_check( ! str_contains($output, '<script>'), 'Rendered output contains no executable injected script');
companion_check(str_contains($output, '<span>Fish &amp; chips</span>'), 'Twig includes use the same escaping policy');
companion_check( ! str_contains($output, '&amp;lt;') and ! str_contains($output, '&amp;amp;'), 'Twig context escaping does not double-encode Fuel view data');
companion_check(str_contains($output, '<p>en</p>'), 'Fuel Twig extension renders actual framework configuration');
file_put_contents(APPPATH.'views/broken.twig', '{{ missing_variable }}');
companion_throws(Twig\Error\RuntimeError::class, static fn() => Parser\View::forge('broken.twig')->render(), 'Configured strict variable errors remain visible');
file_put_contents(APPPATH.'views/fixture.md', "# Synthetic heading\n\nA **strong** paragraph.\n");
$markdown = Parser\View::forge('fixture.md')->render();
companion_check(str_contains($markdown, '<h1>Synthetic heading</h1>'), 'Markdown renderer handles heading');
companion_check(str_contains($markdown, '<strong>strong</strong>'), 'Markdown renderer handles inline markup');
companion_done(array('twig' => Twig\Environment::VERSION, 'markdown' => Michelf\MarkdownExtra::MARKDOWNLIB_VERSION, 'twig_policy' => 'Twig autoescape=html; Fuel auto_encode=false'));
