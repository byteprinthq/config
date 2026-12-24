<?php

declare(strict_types=1);

namespace Config;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/**
 * A file as it was before somebody changed it here. The body is encrypted: settings files hold passwords.
 *
 * @property int $id
 * @property int $server_id
 * @property string $user_name
 * @property string $path
 * @property string $way change, back, begin or icon
 * @property list<string> $changed
 * @property int $size
 * @property string $body base64, encrypted
 * @property CarbonImmutable $created_at
 */
final class Version extends Model
{
    public const ?string UPDATED_AT = null;

    protected $table = 'config_versions';

    protected $guarded = [];

    protected $hidden = ['body'];

    protected function casts(): array
    {
        return ['changed' => 'array', 'body' => 'encrypted', 'created_at' => 'immutable_datetime'];
    }

    /** @param  list<string>  $changed */
    public static function keep(Server $server, User $user, string $path, string $bytes, string $way, array $changed, int $most): self
    {
        $kept = self::query()->create([
            'server_id' => $server->id, 'user_id' => $user->id, 'user_name' => $user->username, 'path' => $path, 'way' => $way,
            'changed' => array_slice($changed, 0, 200), 'size' => strlen($bytes), 'body' => base64_encode($bytes),
        ]);
        $old = self::query()->where('server_id', $server->id)->where('path', $path)->orderByDesc('id')->skip($most)->take(1000)->pluck('id');
        $old->isEmpty() || self::query()->whereIn('id', $old)->delete();

        return $kept;
    }

    public function bytes(): string
    {
        return (string) base64_decode($this->body, true);
    }

    /** @return array<string, mixed> */
    public function shown(): array
    {
        return ['id' => $this->id, 'path' => $this->path, 'way' => $this->way, 'by' => $this->user_name, 'changed' => $this->changed, 'size' => $this->size, 'at' => $this->created_at->toIso8601String()];
    }
}
