<?php

namespace Tests;

use App\Services\Tax;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Tax::flush(); // كاش النوع الافتراضي ثابت داخل العملية
    }
}
