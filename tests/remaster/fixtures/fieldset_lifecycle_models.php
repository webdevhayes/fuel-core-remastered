<?php
class FieldsetLifecycleRow extends \Orm\Model
{
    protected static $_properties=['id'=>['data_type'=>'int'],'parent_id'=>['data_type'=>'int','skip'=>true],'title'=>['data_type'=>'varchar','label'=>'Title','validation'=>['required','required_with'=>['other']]],'secret'=>['data_type'=>'varchar','form'=>['type'=>'hidden']],'omitted'=>['data_type'=>'varchar','form'=>['type'=>false]],'note'=>['data_type'=>'varchar']];
    protected static $_table_name='fieldset_lifecycle_rows';
}
class FieldsetLifecycleParent extends \Orm\Model
{
    protected static $_properties=['id'=>['data_type'=>'int']];
    protected static $_has_many=['rows'=>['model_to'=>'FieldsetLifecycleRow','key_from'=>'id','key_to'=>'parent_id']];
    protected static $_table_name='fieldset_lifecycle_parents';
}
class FieldsetLifecycleCompound extends \Orm\Model
{
    protected static $_primary_key=['id','other'];
    protected static $_properties=['id'=>['data_type'=>'int'],'other'=>['data_type'=>'int']];
}