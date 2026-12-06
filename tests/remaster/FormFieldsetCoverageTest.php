<?php
namespace Fuel\Core\Tests\Remaster;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class FormCoverageModel
{
    public static function set_form_fields($fieldset, $instance = null)
    {
        $fieldset->add('model_name', 'Model name');
        if ($instance) { $fieldset->populate($instance); }
    }
}

final class FormFieldsetCoverageTest extends TestCase
{
    private array $config;
    protected function setUp(): void
    {
        class_exists('Form');
        $this->config = ['form'=>\Config::get('form'), 'security'=>\Config::get('security')];
        \Config::set('security.csrf_auto_token', false);
        \Config::set('form.auto_id', true);
        \Config::set('form.auto_id_prefix', 'form_');
    }
    protected function tearDown(): void
    {
        foreach ($this->config as $key=>$value) { \Config::set($key,$value); }
    }
    private function fieldset(): \Fuel\Core\Fieldset
    {
        return \Fieldset::forge('form-coverage-'.bin2hex(random_bytes(6)), ['form_attributes'=>['action'=>'https://example.test/save']]);
    }

    #[DataProvider('inputTypes')]
    public function testStaticInputHelpersPreserveTypeNameAndEscapedValue(string $method): void
    {
        $html = \Form::$method('account', 'a&b');
        self::assertStringContainsString('type="'.$method.'"', $html);
        self::assertStringContainsString('name="account"', $html);
        self::assertStringContainsString('value="a&amp;b"', $html);
        $form = $this->fieldset()->form();
        $html = $form->$method(['name'=>'account', 'value'=>'a&b']);
        self::assertStringContainsString('type="'.$method.'"', $html);
        self::assertStringContainsString('value="a&amp;b"', $html);
    }
    public static function inputTypes(): array { return [['hidden'],['password'],['reset'],['submit'],['radio'],['checkbox']]; }

    public function testStaticHelpersProduceCompleteEscapedFormMarkup(): void
    {
        self::assertStringContainsString('<form', \Form::open('https://example.test/save', ['token'=>'a&b']));
        self::assertSame('</form>', \Form::close());
        self::assertStringContainsString('<legend>Account</legend>', \Form::fieldset_open(['id'=>'account'], 'Account'));
        self::assertSame('</fieldset>', \Form::fieldset_close());
        self::assertStringContainsString('type="file"', \Form::file('upload'));
        self::assertStringContainsString('type="file"', $this->fieldset()->form()->file(['name'=>'upload']));
        self::assertStringContainsString('>Save</button>', \Form::button('save', 'Save'));
        self::assertStringContainsString('>save</button>', \Form::button('save'));
        self::assertStringContainsString('>Save</button>', \Form::button(['name'=>'save','value'=>'Save']));
        self::assertStringContainsString('>a&amp;b</textarea>', \Form::textarea('bio','a&b'));
        self::assertStringContainsString('>raw</textarea>', \Form::textarea(['name'=>'bio','value'=>'raw','dont_prep'=>true]));
        self::assertStringContainsString('for="form_account"', \Form::label('Account', 'account'));
        self::assertStringContainsString('for="form_account"', \Form::label(['label'=>'Account','id'=>'account']));
        self::assertSame('&lt;&amp;&quot;', \Form::prep_value('<&"'));
        self::assertStringContainsString('value=""', \Form::input(['name'=>'empty']));
        self::assertStringContainsString('checked="checked"', \Form::radio('choice','yes',true));
        self::assertStringContainsString('checked="checked"', \Form::checkbox('choice','yes','yes'));
        self::assertStringNotContainsString('checked', \Form::radio('choice','yes',false));
        self::assertStringNotContainsString('checked', \Form::checkbox('choice','yes',false));
    }

    public function testSelectSupportsGroupsDefaultSelectionAndMultipleNames(): void
    {
        $html = \Form::select('choice', [2], ['Group'=>[1=>'One',2=>'Two & more']], ['multiple'=>true]);
        self::assertStringContainsString('<optgroup label="Group"', $html);
        self::assertStringContainsString('name="choice[]"', $html);
        self::assertStringContainsString('value="2" style="text-indent: 10px;" selected', $html);
        self::assertStringContainsString('Two &amp; more', $html);
        self::assertStringContainsString('value="1" selected', \Form::select(['name'=>'choice','options'=>[1=>'One'],'default'=>1]));
        self::assertStringContainsString('value="1" selected', \Form::select(['name'=>'choice','options'=>[1=>'One'],'value'=>1]));
        $form = $this->fieldset()->form()->set_config('auto_id',false);
        self::assertStringContainsString('for="plain"', $form->label('Label','plain'));
    }

    public function testInvalidInputTypeIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        \Form::input('name','value',['type'=>'unsupported']);
    }
    public function testSelectWithoutOptionsIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        \Form::select(['name'=>'choice']);
    }

    public function testFieldOrderingRenamingDuplicationMovingAndDeletion(): void
    {
        $set = $this->fieldset();
        $first = $set->add(['name'=>'first','label'=>'First','rules'=>[['required']],'value'=>'Ada']);
        $first->add('last','Last');
        $first->add_before('before','',[],[], 'last');
        $first->add_after('after','',[],[], 'first');
        self::assertSame(['first','after','before','last'],array_keys($set->field()));
        $first->set_name('renamed');
        self::assertFalse($set->field('first'));
        self::assertSame($first,$set->field('renamed'));
        $set->duplicate('renamed','copy');
        self::assertNotSame($first,$set->field('copy'));
        self::assertSame('Ada',$set->field('copy')->value);
        $other=$this->fieldset();
        $first->set_fieldset($other);
        self::assertFalse($set->field('renamed'));
        self::assertSame($first,$other->field('renamed'));
        $set->delete('copy')->delete('absent');
        self::assertFalse($set->field('copy'));
    }

    public function testNestedFieldsetsFlattenPopulateAndValidate(): void
    {
        $set = $this->fieldset();
        $child = $this->fieldset();
        $set->add($child);
        $field = $child->add('person[name]','Name')->add_rule('required');
        self::assertSame($set, $child->parent());
        self::assertSame([$child->get_name()=>$child], $set->children());
        self::assertSame($field,$set->field('person[name]',true));
        self::assertFalse($set->field('missing',true));
        self::assertSame([$field],array_values($set->field(null,true)));
        $set->populate(['person'=>['name'=>'Ada']]);
        self::assertSame('Ada',$field->value);
        $set->populate((object)['name'=>'Grace']);
        self::assertSame('Grace',$field->value);
        self::assertTrue($set->validation()->run(['person'=>['name'=>'Lin']]));
        self::assertFalse($field->validated());
        self::assertSame('Lin',$set->validated('person.name'));
        self::assertSame('Lin',$set->input('person.name'));
        self::assertFalse($set->validation()->run(['person'=>['name'=>'']]));
        self::assertInstanceOf(\Fuel\Core\Validation_Error::class,$field->error());
        self::assertNotEmpty($set->error());
        self::assertStringContainsString('Name',$set->show_errors());
    }

    public function testModelPopulationConfigFallbackAndDisabledRendering(): void
    {
        $set = $this->fieldset();
        $form = $set->form();
        $form->add_model(FormCoverageModel::class,['model_name'=>'Ada']);
        self::assertSame('Ada',$form->field('model_name')->value);
        $set->set_config(['nested.option'=>'x','field_template'=>'{field}','form_template'=>'{open}{fields}{close}']);
        self::assertSame('x',$set->get_config('nested.option'));
        self::assertSame(['nested.option'=>'x','missing'=>'fallback'],$set->get_config(['nested.option','missing'],'fallback'));
        self::assertSame('x',$form->get_config(['nested.option'])['nested.option']);
        self::assertArrayHasKey('nested',$form->get_config());
        $form->set_attribute('method','get');
        self::assertSame('get',$form->get_attribute('method'));
        self::assertSame('fallback',$form->get_attribute('missing','fallback'));
        $set->field('model_name')->disable();
        self::assertStringNotContainsString('name="model_name"',$form->build());
        $set->enable('model_name');
        self::assertStringContainsString('name="model_name"',(string)$form);
        self::assertStringContainsString('action="https://example.test/other"',$set->build('https://example.test/other'));
        self::assertStringContainsString('name="model_name"',(string)$set);
        $form->populate(['model_name'=>'Grace']);
        self::assertSame('Grace',$form->field('model_name')->value);
        self::assertSame($set,$form->fieldset());
    }

    #[DataProvider('fieldTypes')]
    public function testFieldBuildsConfiguredControl(string $type, string $needle): void
    {
        $set=$this->fieldset();
        $set->set_config('field_template','{field}{description}');
        $field=$set->add('example','Example',['type'=>$type,'value'=>'a']);
        $field->set_description('Help')->set_options(['a'=>'Alpha','b'=>'Beta']);
        self::assertStringContainsString($needle,$field->build());
        self::assertStringContainsString($needle,(string)$field);
    }
    public static function fieldTypes(): array
    {
        return [['text','type="text"'],['hidden','type="hidden"'],['select','<select'],['textarea','<textarea'],['button','<button'],['checkbox','type="checkbox"'],['radio','type="radio"']];
    }

    public function testFieldSettersAffectRequiredErrorsOptionsAndMarkup(): void
    {
        $set=$this->fieldset();
        $field=$set->add('accept','Accept',['type'=>'checkbox']);
        $field->set_value(true,true);
        self::assertSame('checked',$field->get_attribute('checked'));
        $field->set_attribute(['data-extra'=>'x','title'=>'t'])->set_attribute('title',null);
        self::assertSame(['data-extra'=>'x','title'=>null],$field->get_attribute(['data-extra','title']));
        self::assertArrayHasKey('checked',$field->get_attribute());
        self::assertTrue(isset($field->name));
        self::assertFalse(isset($field->not_present));
        $field->add_rule('required')->delete_rule('required');
        self::assertNull($field->get_attribute('required'));
        $field->set_options('group.a','Alpha')->set_options(['group'=>['b'=>'Beta']]);
        self::assertSame(['group'=>['a'=>'Alpha','b'=>'Beta']],$field->options);
        $field->set_options(['c'=>'Gamma'],null,true);
        self::assertSame(['c'=>'Gamma'],$field->options);
        $field->set_template('{field}')->set_label('Acceptance')->set_type('radio');
        self::assertStringContainsString('type="radio"',$field->build());
        self::assertSame($set,$field->fieldset());
    }
    #[DataProvider('invalidFieldOperations')]
    public function testInvalidFieldOperationsRejectChanges(string $operation): void
    {
        $set=$this->fieldset();
        $first=$set->add('first');
        $set->add('second');
        $this->expectException(\RuntimeException::class);
        switch ($operation) {
            case 'duplicate missing': $set->duplicate('missing','copy'); break;
            case 'duplicate existing': $set->duplicate('first','second'); break;
            case 'rename existing': $first->set_name('second'); break;
            case 'before missing': $set->add_before('new','',[],[],'missing'); break;
            case 'after missing': $set->add_after('new','',[],[],'missing'); break;
            case 'enable missing': $set->enable('missing'); break;
            case 'disable missing': $set->disable('missing'); break;
            case 'add existing object': $set->add(new \Fieldset_Field('first')); break;
            case 'add empty fieldset': $set->add(new \Fieldset); break;
            case 'empty field': new \Fieldset_Field(''); break;
            case 'second parent': $child=$this->fieldset(); $set->add($child); $child->set_parent($this->fieldset()); break;
            case 'circular parent': $child=$this->fieldset(); $set->add($child); $child->set_parent($set); break;
            case 'invalid tabular parent': $set->set_tabular_form('unused','rows',new \stdClass); break;
        }
    }
    public static function invalidFieldOperations(): array
    {
        return array_map(static fn($operation)=>[$operation], ['duplicate missing','duplicate existing','rename existing','before missing','after missing','enable missing','disable missing','add existing object','add empty fieldset','empty field','second parent','circular parent','invalid tabular parent']);
    }
    public function testEmptyNameRejectedBeforeAdding(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->fieldset()->add([]);
    }
    public function testExistingFieldsAndFieldsetsAreRetained(): void
    {
        $name='reuse-fieldset-'.bin2hex(random_bytes(6));
        $set=\Fieldset::forge($name);
        self::assertSame($set,\Fieldset::forge($name));
        $field=$set->add('name');
        self::assertSame($field,$set->add('name'));
        self::assertInstanceOf(\Fuel\Core\Fieldset::class,\Fieldset::instance());
        $configured=new \Fieldset(['form_attributes'=>['action'=>'https://example.test/']]);
        self::assertStringContainsString('<form',$configured->build());
        $form=\Form::forge('standalone-form-'.bin2hex(random_bytes(6)));
        self::assertNotEmpty($form->fieldset()->get_name());
        self::assertFalse(\Form::instance('missing-form-coverage'));
        self::assertSame($set->form(),\Form::instance($name));
        $this->expectException(\DomainException::class);
        \Form::forge($name);
    }
    public function testRepopulationUsesValidationInputAndSkipsCsrfValue(): void
    {
        $set=$this->fieldset();
        $name=$set->add('name');
        $csrf=$set->add(\Config::get('security.csrf_token_key','fuel_csrf_token'))->set_value('original-token');
        $set->validation()->run(['name'=>'posted', $csrf->name=>'untrusted-token']);
        $set->populate(['name'=>'default'],true);
        self::assertSame('posted',$name->value);
        self::assertSame('original-token',$csrf->value);
        $set->form()->repopulate();
        self::assertSame('posted',$name->input());
    }
    public function testSingleChoiceAndAbsentControlsAndInlineErrorTemplates(): void
    {
        $set=$this->fieldset();
        $set->set_config(['field_template'=>'{label}{field}{error_msg}{error_class}{description}', 'inline_errors'=>true, 'error_template'=>'<b>{error_msg}</b>', 'error_class'=>'invalid']);
        $field=$set->add('single','Single',['type'=>'checkbox'])->add_rule('required');
        $set->validation()->run(['single'=>'']);
        self::assertStringContainsString('<b>',$field->build());
        self::assertStringContainsString('invalid',$field->build());
        $field->set_type('radio')->set_value('yes');
        self::assertStringContainsString('type="radio"',$field->build());
        $field->set_type('checkbox')->set_options(['yes'=>'Yes','no'=>'No'])->set_template('{field}');
        self::assertStringContainsString('name="single[0]"',$field->build());
        $set->set_config('auto_id',false);
        $field->set_attribute('id',null);
        self::assertStringContainsString('name="single[1]"',$field->build());
        $field->set_type(false);
        self::assertSame('',$field->build());
        self::assertStringContainsString('type="text"',$set->form()->build_field($set->add('built')));
        self::assertStringContainsString('type="text"',$set->form()->build_field('built'));
    }    public function testCsrfFormAddsMatchingHiddenTokenAndValidationRule(): void
    {
        $property=new \ReflectionProperty(\Security::class,'csrf_token');
        $previous=$property->getValue();
        $property->setValue(null,'coverage-csrf-token');
        \Config::set('security.csrf_mode','legacy');
        \Config::set('security.csrf_auto_token',true);
        try {
            $form=$this->fieldset()->form();
            self::assertSame($form,$form->add_csrf());
            $field=$form->field(\Config::get('security.csrf_token_key','fuel_csrf_token'));
            self::assertSame('coverage-csrf-token',$field->value);
            self::assertSame([['Security','check_token'],[]],$field->rules[0]);
            self::assertStringContainsString('value="coverage-csrf-token"',$form->open('https://example.test/save'));
            self::assertStringContainsString('value="coverage-csrf-token"',\Form::csrf());
        } finally { $property->setValue(null,$previous); }
    }
    public function testOpenBuildsCurrentAndRelativeActions(): void
    {
        $form=$this->fieldset()->form()->set_config('form_attributes',[]);
        self::assertStringContainsString('action="https://example.test/save"',$form->open('save'));
        self::assertStringContainsString('checked="checked"',$form->radio('choice','yes','yes'));
        self::assertStringContainsString('checked="checked"',$form->checkbox('choice','yes',true));
        self::assertSame(['auto_id'=>true,'missing'=>'fallback'],$form->get_config(['auto_id','missing'],'fallback'));
    }
    public function testModelCanPopulateFromAnObjectInstance(): void
    {
        $set=$this->fieldset();
        $set->add_model(new FormCoverageModel,(object)['model_name'=>'Ada']);
        self::assertSame('Ada',$set->field('model_name')->value);
    }
    public function testChildAndGrandchildContainersRenderFieldsetMarkup(): void
    {
        $set=$this->fieldset();
        $child=$this->fieldset()->set_fieldset_tag('fieldset');
        $child->add('child','Child');
        $set->add($child);
        $second=$this->fieldset();
        $second->add('other','Other');
        $set->add($second);
        self::assertStringContainsString('<fieldset',$set->build());
        self::assertStringContainsString('name="child"',$set->build());
    }
    public function testFieldStringConversionKeepsRenderingErrorsVisible(): void
    {
        $field=$this->fieldset()->add('broken')->set_type('invalid-input');
        self::assertStringContainsString('not a valid input type',(string)$field);
    }}
