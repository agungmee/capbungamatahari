<?php

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| Suite Pest bawaan Laravel: Feature tests memakai TestCase (RefreshDatabase
| dipakai per-file), Unit tests bebas.
|
*/

uses(Tests\TestCase::class, Illuminate\Foundation\Testing\RefreshDatabase::class)->in('Feature');

require __DIR__.'/PestHelpers.php';
