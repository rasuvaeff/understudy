<?php

declare(strict_types=1);

namespace Rasuvaeff\Understudy\Tests\Fixture\Ref;

class RealSelfHolder implements SelfHolder
{
    public ?SelfHolder $held = null;

    public int $calls = 0;

    #[\Override]
    public function &self(): SelfHolder
    {
        ++$this->calls;
        $this->held = $this;

        return $this->held;
    }
}
