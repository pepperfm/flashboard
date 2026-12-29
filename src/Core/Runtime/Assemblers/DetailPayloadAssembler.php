<?php

declare(strict_types=1);

namespace Pepperfm\Flashboard\Core\Runtime\Assemblers;

use Illuminate\Container\Attributes\Singleton;
use Pepperfm\Flashboard\Contracts\Detail\DetailContract;
use Pepperfm\Flashboard\Contracts\Detail\FormattableDetailContract;
use Pepperfm\Flashboard\Contracts\Resources\Resource;
use Pepperfm\Flashboard\Core\Detail\Builders\Detail;
use Pepperfm\Flashboard\Core\Runtime\Payloads\DetailPayload;

#[Singleton]
final class DetailPayloadAssembler
{
    /**
     * @param class-string<resource> $resourceClass
     */
    public function assemble(string $resourceClass): DetailPayload
    {
        return $this->fromDetail($resourceClass::detail(Detail::make()));
    }

    /** @return array<string, \Closure> */
    public function stateFormatters(DetailContract $detail): array
    {
        return $detail instanceof FormattableDetailContract ? $detail->stateFormatters() : [];
    }

    public function fromDetail(DetailContract $detail): DetailPayload
    {
        return new DetailPayload($detail->toArray());
    }
}
