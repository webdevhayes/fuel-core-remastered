<?php
namespace Fuel\Core\Tests\Remaster;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ValidationCoverageRules
{
    public static function _validation_upper($value) { return strtoupper($value); }
    public static function reject($value) { return false; }
}
class ValidationCoverageChildRules extends ValidationCoverageRules {}
class ValidationCoverageModel
{
    public static function set_form_fields($fieldset) { $fieldset->add('model_name'); }
}

final class ValidationRuleCoverageTest extends TestCase
{
    private function validation(): \Fuel\Core\Validation
    {
        return \Validation::forge('rule-coverage-'.bin2hex(random_bytes(6)));
    }

    #[DataProvider('rules')]
    public function testRuleBoundaries(string $rule, array $arguments, $expected): void
    {
        $validation = $this->validation();
        self::assertSame($expected, $validation->{'_validation_'.$rule}(...$arguments));
    }

    public static function rules(): array
    {
        return [
            ['required', [0], true], ['required', [false], false],
            ['match_value', ['2', [1, 2]], true], ['match_value', ['2', [1, 2], true], false],
            ['match_value', ['a', 'b'], false], ['match_value', ['', 'b'], true],
            ['match_pattern', ['ab', '/^a./'], true], ['match_pattern', ['ab', '/^z/'], false],
            ['match_collection', ['b', 'a', 'b'], true], ['match_collection', ['2', [2], true], false],
            ['min_length', ['éa', 2], true], ['min_length', ['a', 2], false],
            ['max_length', ['aa', 2], true], ['max_length', ['aaa', 2], false],
            ['exact_length', ['aa', 2], true], ['exact_length', ['a', 2], false],
            ['valid_email', ['ada@example.test'], true], ['valid_email', ['broken'], false],
            ['valid_emails', [''], true], ['valid_emails', ['a@example.test; b@example.test', ';'], true], ['valid_emails', ['a@example.test,broken'], false],
            ['valid_url', ['https://example.test/path'], true], ['valid_url', ['bad'], false],
            ['valid_ip', ['127.0.0.1', 'ipv4'], true], ['valid_ip', ['::1', 'ipv6'], true], ['valid_ip', ['::1'], true], ['valid_ip', ['::1', 'ipv4'], false],
            ['valid_string', ['', 'alpha'], true], ['valid_string', ['Abc', 'alpha'], true],
            ['valid_string', ['Ab2', 'alpha_numeric'], true], ['valid_string', ['Å', 'specials'], true],
            ['valid_string', ['a-2_b', 'url_safe'], true], ['valid_string', ['2', 'integer'], true],
            ['valid_string', ['2.5', 'float'], true], ['valid_string', ['\'"', 'quotes'], true],
            ['valid_string', ['/\\', 'slashes'], true], ['valid_string', ["a 2\n\t!?(){}", 'all'], true],
            ['valid_string', ['a', 'unknown'], false], ['valid_string', ['ABC', ['alpha', 'uppercase']], true],
            ['valid_string', ['abc', ['alpha', 'lowercase']], true], ['valid_string', ['x,y', ['alpha', 'commas']], true],
            ['valid_string', ['anything', []], true], ['valid_string', ['abc1', 'alpha'], false],
            ['numeric_min', ['2.5', 2], true], ['numeric_min', [1, 2], false],
            ['numeric_max', ['2.5', 3], true], ['numeric_max', [4, 3], false],
            ['numeric_between', [2, 1, 3], true], ['numeric_between', [4, 1, 3], false],
            ['valid_date', [''], true], ['valid_date', ['2024-02-29'], true], ['valid_date', ['not a date'], false],
            ['valid_date', ['2024-02-29', 'Y-m-d'], '2024-02-29'], ['valid_date', ['2023-02-29', 'Y-m-d'], false],
            ['valid_date', ['2023-02-29', 'Y-m-d', false], '2023-03-01'],
            ['trim', [' a '], 'a'], ['trim', [0], 0],
        ];
    }

    public function testNestedInputPartialRunsAndCallbackTransforms(): void
    {
        $v = $this->validation();
        $v->add_field('person[name]', 'Name', 'trim|required');
        $v->add('optional', 'Optional')->add_rule('required');
        $v->add('number')->add_rule(['trimmed' => static fn($value) => trim($value)]);
        self::assertTrue($v->run(['person' => ['name' => ' Ada '], 'number' => ' 2 '], true));
        self::assertSame(['person' => ['name' => 'Ada'], 'number' => '2'], $v->validated());
        self::assertSame(' Ada ', $v->input('person[name]'));
        self::assertSame('fallback', $v->validated('optional', 'fallback'));
        self::assertSame('missing', $v->input('absent.child', 'missing'));
        self::assertSame('missing', $v->input('absent', 'missing'));
        self::assertArrayHasKey('person', $v->input());
        self::assertTrue($v->run(['optional' => 'yes'], ['optional']));
        self::assertSame(['optional' => 'yes'], $v->validated());
        self::assertNull(\Validation::active());
        self::assertNull(\Validation::active_field());
    }

    public function testRelatedFieldsReportErrorsAndClearAfterSuccessfulRun(): void
    {
        $v = $this->validation();
        $v->add('password', 'Password');
        $v->add('confirmation', 'Confirmation')->add_rule('match_field', 'password');
        $v->add('detail', 'Detail')->add_rule('required_with', 'password');
        self::assertFalse($v->run(['password' => 'secret', 'confirmation' => 'other', 'detail' => '']));
        self::assertCount(2, $v->error());
        self::assertSame('match_field', $v->error('confirmation')->rule);
        self::assertSame('required_with', $v->error('detail')->rule);
        self::assertSame('fallback', $v->error_message('missing', 'fallback'));
        self::assertSame('fallback', $v->error('missing', 'fallback'));
        self::assertCount(2, $v->error_message());
        self::assertStringContainsString('<li>', $v->show_errors());
        self::assertTrue($v->run(['password' => 'secret', 'confirmation' => 'secret', 'detail' => 'present']));
        self::assertSame('clean', $v->show_errors(['no_errors' => 'clean']));
    }

    public function testCallablePriorityTemporaryRulesAndRemoval(): void
    {
        $v = $this->validation();
        $v->add_callable(ValidationCoverageRules::class)->add_callable(ValidationCoverageRules::class);
        $v->add_callable(ValidationCoverageChildRules::class)->add_callable(ValidationCoverageRules::class);
        $object = new ValidationCoverageChildRules;
        $v->add_callable($object);
        $v->add('name')->add_rule('upper')->add_rule('strtolower')->add_rule(static fn($value) => $value.'!');
        self::assertTrue($v->run(['name' => 'Ada'], false, [ValidationCoverageRules::class]));
        self::assertSame('ada!', $v->validated('name'));
        self::assertContains($object, $v->callables());
        $v->remove_callable(ValidationCoverageChildRules::class);
        self::assertNotContains(ValidationCoverageChildRules::class, $v->callables());
        $v->add('static')->add_rule([ValidationCoverageRules::class, 'reject']);
        $v->add('object')->add_rule([$object, 'reject']);
        self::assertFalse($v->run(['name'=>'Ada', 'static'=>'x', 'object'=>'y']));
        self::assertStringContainsString(':reject', $v->error('static')->rule);
    }

    public function testInvalidCallableRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->validation()->add_callable('ThisValidationClassDoesNotExist');
    }

    public function testFieldMessagesOverrideInstanceAndLanguageMessages(): void
    {
        $v = $this->validation();
        $field = $v->add('name', 'Full name')->add_rule('required');
        $v->set_message('required', ':label is missing');
        self::assertSame(':label is missing', $v->get_message('required'));
        self::assertFalse($v->run(['name'=>'']));
        self::assertSame('Full name is missing', $v->error_message('name'));
        $field->set_error_message('required', 'A name is required');
        self::assertSame('A name is required', (string) $v->error('name'));
        $v->set_message('required', null);
        self::assertFalse($v->get_message('required'));
        $field->set_error_message(null, 'All rules fail');
        self::assertSame('All rules fail', $field->get_error_message('unknown'));
    }

    public function testErrorTagsRenderArraysBooleansObjectsAndQuotedLabels(): void
    {
        $old = \Config::get('validation.quote_labels');
        \Config::set('validation.quote_labels', true);
        try {
            $field = $this->validation()->add('items', ['label'=>'Item names']);
            $stringable = new class { public function __toString() { return 'object text'; } };
            $error = new \Validation_Error($field, ['a','b'], ['custom'=>null], [[['nested'], new \stdClass, true, false], true, false, $stringable, new \stdClass]);
            self::assertSame('<p>items|"Item names"|a, b|custom|(array), (object), true, false|true|false|object text|stdClass</p>', $error->get_message(':field|:label|:value|:rule|:param:1|:param:2|:param:3|:param:4|:param:5', '<p>', '</p>'));
            self::assertSame('Validation rule custom failed for Item names', (new \Validation_Error($this->validation()->add('plain','Item names'), '', ['custom'=>null], []))->get_message());
        } finally { \Config::set('validation.quote_labels', $old); }
    }

    public function testForgeReusesNamedFieldsetAndRejectsExistingValidation(): void
    {
        $name = 'validation-existing-'.bin2hex(random_bytes(6));
        $fieldset = \Fieldset::forge($name);
        $v = \Validation::forge($name);
        self::assertSame($fieldset, $v->fieldset());
        self::assertSame($v, \Validation::instance($name));
        self::assertFalse(\Validation::instance('missing-coverage-validation'));
        $this->expectException(\DomainException::class);
        \Validation::forge($fieldset);
    }
    public function testLegacyRuleParametersAndUnknownCallbacks(): void
    {
        $v=$this->validation();
        $v->add_field('pattern','Pattern','match_pattern[/^[a,b]+$/]');
        $v->add_field('string','String','valid_string[alpha,numeric]');
        $v->add('unknown')->add_rule('missing_validation_coverage_rule');
        $v->add('object')->add_rule([new \stdClass,'missing']);
        $v->add('class')->add_rule([\stdClass::class,'missing']);
        self::assertTrue($v->run(['pattern'=>'a,b','string'=>'abc2','unknown'=>'kept','object'=>'kept','class'=>'kept']));
        self::assertSame('kept',$v->validated('unknown'));
        self::assertFalse($v->run());
        self::assertSame($v,$v->add_model(ValidationCoverageModel::class));
        self::assertNotFalse($v->field('model_name'));
    }

    public function testNonLeadingCallableCanBeRemoved(): void
    {
        $v=$this->validation();
        $a=new ValidationCoverageRules;
        $b=new \stdClass;
        $v->add_callable($a)->add_callable($b)->remove_callable($a);
        self::assertNotContains($a,$v->callables());
        self::assertContains($b,$v->callables());
    }
}
