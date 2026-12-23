<?php

declare(strict_types=1);

namespace Magna\Dms\Support;

use Illuminate\Database\Eloquent\Model;

/** A model's primary key as the string every DMS table stores it as. */
final class ModelId
{
    public static function of(Model $model): string
    {
        $key = $model->getKey();

        return is_scalar($key) ? (string) $key : '';
    }
}
