<?php

arch('env() is only read in config files')
    ->expect('env')
    ->not->toBeUsed();

arch('no debugging helpers are left in the code')
    ->expect(['dd', 'dump', 'ray', 'var_dump'])
    ->not->toBeUsed();
