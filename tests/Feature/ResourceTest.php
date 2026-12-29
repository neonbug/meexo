<?php namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ResourceTest extends TestCase {

	public function testTableHasIndexes()
	{
		$this->assertTrue(Schema::hasIndex('resource', [ 'table_name', 'id_row', 'id_language', 'column_name' ]));
		$this->assertTrue(Schema::hasIndex('resource', [ 'column_name', 'id_language', 'table_name' ]));
	}

	// indexes have a size limit, which must not apply to contents
	public function testLongValuesCanBeSaved()
	{
		$value = '';
		while (strlen($value) < 100000) $value .= bin2hex(random_bytes(50)); // random, so that it can't be compressed

		$repo = $this->app->make('ResourceRepository');
		$repo->setValues('news', 1, [ 1 => [ 'contents' => $value ] ]);
		$this->assertSame($value, $repo->getValues('news', 1)[1]['contents']);
		$repo->deleteValues('news', [ 1 ]);
		$this->assertSame(0, DB::table('resource')->count());
	}

}
