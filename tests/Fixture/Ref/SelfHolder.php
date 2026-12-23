<?php

declare(strict_types=1);

namespace Rasuvaeff\Understudy\Tests\Fixture\Ref;

interface SelfHolder
{
    public function &self(): self;
}
