<?php
namespace Fuel\Core\Tests\Remaster;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\DataProvider;
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class FieldsetOrmLifecycleCoverageTest extends TestCase
{
    protected function setUp():void
    {
        $orm=getenv('FUEL_ORM_PATH')?:dirname(rtrim(COREPATH,DIRECTORY_SEPARATOR)).'/fuel-orm-remastered';
        self::assertFileExists($orm.'/bootstrap.php','Provision the real fuel-orm-remastered sibling or set FUEL_ORM_PATH for Core tabular form integration tests.');
        require_once $orm.'/bootstrap.php';require_once $orm.'/classes/model.php';\Config::load(require $orm.'/config/orm.php','orm');require_once __DIR__.'/fixtures/fieldset_lifecycle_models.php';\Request::forge('fieldset_lifecycle',false);
    }
    private function parentModel():\FieldsetLifecycleParent
    {
        $parent=\FieldsetLifecycleParent::forge(['id'=>1],false);
        $parent->rows=[\FieldsetLifecycleRow::forge(['id'=>11,'parent_id'=>1,'title'=>'First title','secret'=>'hidden','note'=>'Note'],false),\FieldsetLifecycleRow::forge(['id'=>12,'parent_id'=>1,'title'=>'Second title'],false)];return $parent;
    }
    public function testTabularFormUsesRealModelPropertiesAndRequiredRules():void
    {
        $form=\Fieldset::forge('tabular_real');self::assertSame($form,$form->set_tabular_form(\FieldsetLifecycleRow::class,'rows',$this->parentModel(),1,null,true));
        self::assertSame('rows',$form->get_tabular_form());self::assertCount(3,$form->children());
        $row=$form->field('rows_row_11');$title=$row->field('rows[11][title]');self::assertTrue($title->get_attribute('disabled'));self::assertTrue($title->get_attribute('readonly'));self::assertSame('First title',$title->value);self::assertNotContains('required',array_column($title->rules,0));
        $blank=$form->field('rows_new_0')->field('rows_new[0][title]');self::assertNotContains('required',array_column($blank->rules,0));self::assertNotContains('required_with',array_column($blank->rules,0));
        $html=$form->build('/submit');self::assertStringContainsString('<thead><tr>',$html);self::assertStringContainsString('rows_col_title',$html);self::assertStringNotContainsString('rows_col_secret',$html);self::assertStringNotContainsString('rows_col_omitted',$html);self::assertStringContainsString('Delete?',$html);self::assertStringContainsString('First title',$html);
    }
    #[DataProvider('pages')]
    public function testTabularPaginationBoundsAndBlankRows(int $page,int $blanks,int $count):void
    {
        $pagination=\Pagination::forge('tabular_pages',['uri_segment'=>'page','per_page'=>1,'current_page'=>$page,'pagination_url'=>'http://example.test/rows']);
        $form=\Fieldset::forge('tabular_paged')->set_tabular_form(\FieldsetLifecycleRow::class,'rows',$this->parentModel(),$blanks,$pagination);
        self::assertCount($count,$form->children());$html=$form->build('/submit');self::assertStringContainsString('<table>',$html);self::assertSame(2+$blanks,$pagination->total_items);
    }
    public static function pages():array{return [[1,1,1],[2,0,1],[3,1,1]];}
    #[DataProvider('invalidForms')]
    public function testInvalidTabularMetadataIsRejected(string $model,string $relation,bool $parent,string $message):void
    {
        $this->expectException(\RuntimeException::class);$this->expectExceptionMessage($message);\Fieldset::forge('invalid_tabular')->set_tabular_form($model,$relation,$parent?$this->parentModel():new \stdClass());
    }
    public static function invalidForms():array{return [[\FieldsetLifecycleRow::class,'rows',false,'not an ORM'],[\FieldsetLifecycleRow::class,'missing',true,'not a valid relation'],[\FieldsetLifecycleCompound::class,'rows',true,'primary key information'],['Unknown_Tabular_Model','rows',true,'primary key information']];}
    public function testConstructorRetainsExplicitValidationAndFormInstances():void
    {
        $validation=\Validation::forge('explicit_lifecycle');$form=\Form::forge();$fieldset=\Fieldset::forge('explicit_lifecycle_fields',['validation_instance'=>$validation,'form_instance'=>$form]);self::assertSame($validation,$fieldset->validation(false));self::assertSame($form,$fieldset->form(false));
    }
    public function testNegativeBlankRowsAndExplicitFormInstance():void
    {
        $fieldset=\Fieldset::forge('no_blanks')->set_tabular_form(\FieldsetLifecycleRow::class,'rows',$this->parentModel(),-1);self::assertCount(2,$fieldset->children());
        $form=\Form::forge();self::assertSame($form,$fieldset->form($form));$legacy=new \Form();self::assertSame($legacy,$fieldset->form($legacy));
        $parent=\Fieldset::forge('cycle_parent');$child=\Fieldset::forge('cycle_child');(new \ReflectionMethod(\Fieldset::class,'add_child'))->invoke($parent,$child);
        $this->expectException(\RuntimeException::class);$child->set_parent($parent);
    }
}