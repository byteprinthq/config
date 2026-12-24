<?php

declare(strict_types=1);

namespace Config;

use Illuminate\Database\Eloquent\Model;

/**
 * A description the owner added.
 *
 * @property string $key
 * @property string $user_name
 * @property string $body the JSON as it was uploaded
 */
final class Game extends Model
{
    protected $table = 'config_games';

    protected $guarded = [];
}
