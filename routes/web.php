<?php

if (config('app.surface') === 'admin') {
    require __DIR__.'/admin.php';

    return;
}

require __DIR__.'/storefront.php';
