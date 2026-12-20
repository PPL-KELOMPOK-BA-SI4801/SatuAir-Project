<?php

require dirname(__DIR__, 2).'/vendor/autoload.php';

// PHPUnit Dusk saja; tidak dimuat oleh aplikasi kerja atau tes Unit/Feature.
\Tests\Browser\Support\NativeDuskRuntime::start();
