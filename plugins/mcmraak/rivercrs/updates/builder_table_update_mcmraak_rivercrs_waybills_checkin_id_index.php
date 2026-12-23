<?php namespace Mcmraak\Rivercrs\Updates;

use DB;
use October\Rain\Database\Updates\Migration;

class BuilderTableUpdateMcmraakRivercrsWaybillsCheckinIdIndex extends Migration
{
    public function up()
    {
        DB::statement(
            'CREATE INDEX mcmraak_rivercrs_waybills_checkin_id_index '
            . 'ON mcmraak_rivercrs_waybills (checkin_id) '
            . 'ALGORITHM=INPLACE LOCK=NONE'
        );
    }

    public function down()
    {
        DB::statement(
            'DROP INDEX mcmraak_rivercrs_waybills_checkin_id_index ON mcmraak_rivercrs_waybills'
        );
    }
}
