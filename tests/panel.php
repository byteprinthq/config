<?php

// Every route through the real panel and a real node, on a server of its own that is deleted again.
// docker cp tests/panel.php <panel>:/tmp/config-test.php && docker cp tests/files <panel>:/tmp/config-files && docker exec <panel> php /tmp/config-test.php
declare(strict_types=1);

use Config\Game;
use Config\Version;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Pterodactyl\Contracts\Servers\CreatesServers;
use Pterodactyl\Contracts\Servers\DeletesServers;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Facades\Extensions;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Subuser;
use Pterodactyl\Models\User;

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
$app->bind(Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, fn () => new class
{
    public function handle($request, $next)
    {
        return $next($request);
    }
});

$wrong = $asked = $told = 0;
$is = function (string $what, mixed $want, mixed $got) use (&$wrong, &$asked): void {
    $asked++;
    if ($want !== $got) {
        $wrong++;
        echo "WRONG $what: wanted ", json_encode($want), ', got ', json_encode($got), "\n";
    }
};
$last = null;
$send = function (?User $user, string $method, string $path, array $body = [], array $files = []) use ($app, $kernel, &$last): int {
    $app->forgetScopedInstances();
    foreach ($app['router']->getRoutes() as $route) {
        $route->flushController();
    }
    $server = ['HTTP_ACCEPT' => 'application/json'] + ($files ? [] : ['CONTENT_TYPE' => 'application/json']);
    $request = Request::create($path, $method, $method === 'GET' ? $body : [], [], $files, $server, $method === 'GET' || $files ? null : json_encode($body));
    $app->instance('request', $request);
    $app['auth']->forgetGuards();
    if ($user) {
        $app['auth']->guard('web')->setUser($user->fresh());
    }
    $last = $kernel->handle($request);
    if ($last->getStatusCode() === 500) {
        echo "500 $method $path: ", substr($last->getContent(), 0, 700), "\n";
    }

    return $last->getStatusCode();
};
$ask = function (?User $user, string $method, string $path, array $body = [], array $files = []) use ($send, &$server, &$last, &$told): int {
    $code = $send($user, $method, "/api/client/servers/$server->uuid/extensions/config$path", $body, $files);
    // Passwords leave the panel in one answer only: to somebody who asked for that one.
    foreach ($path === '/secret' ? [] : ['long-and-secret', 'brand-new-one', 'secret12', 'secret34'] as $secret) {
        $told += (int) str_contains($last->getContent(), $secret);
    }

    return $code;
};
$own = fn (?User $user, string $method, string $path = '', array $body = []): int => $send($user, $method, "/api/admin/extensions/config$path", $body);
$json = function (?string $key = null) use (&$last): mixed {
    return data_get(json_decode($last->getContent(), true), $key);
};

$admin = User::query()->where('username', 'admin')->firstOrFail();
$person = fn (string $name): User => User::query()->forceCreate(['uuid' => (string) Str::uuid(), 'username' => "conff-$name", 'email' => "conff-$name@example.test", 'name_first' => 'Config', 'name_last' => $name, 'password' => Str::random(60), 'language' => 'en', 'root_admin' => false]);
User::query()->where('username', 'like', 'conff-%')->delete();
[$full, $plain, $stranger, $viewer, $half] = [$person('full'), $person('plain'), $person('stranger'), $person('viewer'), $person('half')];
$egg = Egg::query()->where('name', 'Test game')->firstOrFail();
$server = app(CreatesServers::class)->create(['name' => 'Config test', 'description' => '', 'owner_id' => $admin->id, 'egg_id' => $egg->id, 'image' => '~byteprint-game:1', 'startup' => 'python /game.py', 'environment' => [],
    'memory' => 128, 'swap' => 0, 'disk' => 100, 'io' => 500, 'cpu' => 50, 'database_limit' => 0, 'allocation_limit' => 1, 'backup_limit' => 0, 'allocation_id' => Allocation::query()->whereNull('server_id')->value('id')]);
$settings = Extensions::settings('config');
$own($admin, 'GET');
$before = $json('locks');
$keep = $settings->get('keep');
$valheim = $writes = null;

try {
    for ($wait = 0; $wait < 60 && $server->fresh()->status !== null; $wait++) {
        sleep(1);
    }
    $server = $server->fresh();
    $is('installed', null, $server->status);
    $rights = ['file.read', 'file.read-content', 'file.create', 'file.update', 'startup.read', 'startup.update', 'ext.config.view', 'ext.config.change'];
    foreach ([[$full, $rights], [$plain, ['file.read', 'file.read-content', 'file.update']], [$viewer, ['file.read', 'file.read-content', 'ext.config.view']], [$half, ['file.read', 'file.read-content', 'ext.config.view', 'ext.config.change']]] as [$user, $list]) {
        Subuser::query()->forceCreate(['user_id' => $user->id, 'server_id' => $server->id, 'permissions' => ['websocket.connect', ...$list]]);
    }
    $files = Daemon::server($server)->files();
    $write = fn (string $path, string $text) => $files->putContent($path, $text);
    $read = fn (string $path): string => $files->getContent($path);
    $example = fn (string $name): string => file_get_contents("/tmp/config-files/$name");
    $list = fn (array $values): array => array_map(fn ($key, $value) => ['key' => (string) $key, 'value' => $value], array_keys($values), $values);
    $own($admin, 'PUT', '/locks', ['locks' => []]);

    // The panel asks for Chinese as "zh", whatever the folder is called.
    $words = app('translator')->getLoader();
    foreach (['ar', 'de', 'fr', 'es', 'ru', 'zh', 'zh-Hans'] as $code) {
        $is("words in $code", true, isset($words->load($code, 'ui', 'ext-config')['title']));
        $is("log in $code", true, isset($words->load($code, 'activity')['server']['config']['change']));
    }

    // Nothing there, then the files are found.
    $is('empty server', 200, $ask($full, 'GET', ''));
    $is('no files', [], $json('files'));
    $props = $example('server.properties');
    $write('/server.properties', $props);
    $write('/spigot.yml', $example('spigot.yml'));
    $write('/velocity.toml', $example('velocity.toml'));
    $is('overview', 200, $ask($full, 'GET', ''));
    $games = array_column($json('files'), 'game');
    sort($games);
    $is('found', ['minecraft-java', 'spigot', 'velocity'], $games);
    $is('icon there', true, $json('icon'));
    $mc = ['game' => 'minecraft-java', 'path' => 'server.properties'];

    // Who may do what.
    $is('open', 200, $ask($full, 'GET', '/file', $mc));
    $hash = $json('hash');
    $ok = ['hash' => $hash, 'values' => $list(['difficulty' => 'peaceful'])];
    $routes = [['GET', '', [], 1], ['GET', '/file', $mc, 1], ['PUT', '/file', $mc + $ok, 0], ['POST', '/compare', $mc + $ok, 0], ['POST', '/begin', $mc, 0], ['GET', '/versions', $mc, 1], ['GET', '/versions/1', $mc, 2],
        ['POST', '/versions/1/back', $mc + $ok, 0], ['GET', '/icon', [], 1], ['POST', '/icon', [], 0], ['DELETE', '/icon', [], 0], ['POST', '/icon/back', [], 0]];
    foreach ($routes as [$method, $path, $body, $view]) {
        $is("nobody $method $path", 401, $ask(null, $method, $path, $body));
        $is("stranger $method $path", 404, $ask($stranger, $method, $path, $body));
        $is("plain $method $path", 403, $ask($plain, $method, $path, $body));
        $is("viewer $method $path", [403, 200, 404][$view], $ask($viewer, $method, $path, $body));
    }
    foreach (['PUT' => '/file', 'POST' => '/begin'] as $method => $path) {
        $is("no file right $path", 403, $ask($half, $method, $path, $mc + $ok));
    }
    $is('nothing happened', $props, $read('/server.properties'));

    // Wrong input.
    foreach ([['game' => 'nothing', 'path' => 'server.properties'], ['game' => 'spigot', 'path' => 'server.properties'], ['game' => 'minecraft-java', 'path' => '../server.properties'], ['game' => 'minecraft-java', 'path' => '/etc/passwd'], ['game' => 'minecraft-java', 'path' => ['x']], ['game' => ['x']], []] as $n => $body) {
        $code = $ask($admin, 'GET', '/file', $body);
        $is("wrong file $n ($code)", true, in_array($code, [403, 404, 422], true));
        $code = $ask($admin, 'PUT', '/file', $body + $ok);
        $is("wrong save $n ($code)", true, in_array($code, [403, 404, 422], true));
    }
    foreach ([['max-players', 'many', 'number'], ['difficulty', 'nightmare', 'value'], ['pvp', 'maybe', 'value'], ['server-port', '70000', 'range'], ['level-seed', "1\nop-permission-level=4", 'characters'], ['max-players', ['a'], null], ['max-players', null, null]] as [$key, $value, $why]) {
        $is("refused $key", 422, $ask($full, 'PUT', '/file', $mc + ['hash' => $hash, 'values' => $list([$key => $value])]));
        $why === null || $is("why $key", $why, $json('stop'));
    }
    foreach ([['values' => 'x', 'hash' => $hash], ['values' => [['key' => 5]], 'hash' => $hash], ['hash' => $hash]] as $n => $body) {
        $is("wrong values $n", 422, $ask($full, 'PUT', '/file', $mc + $body));
    }
    $is('no hash', 409, $ask($full, 'PUT', '/file', $mc + ['values' => $list(['difficulty' => 'hard'])]));
    $is('still nothing happened', $props, $read('/server.properties'));

    // Compare, save, versions, back.
    $values = $list(['difficulty' => 'peaceful', 'motd' => '§6Hearthside §oSMP']);
    $is('compare', 200, $ask($full, 'POST', '/compare', $mc + ['values' => $values]));
    $is('compared', 2, count($json('changes')));
    $is('compare wrote nothing', $props, $read('/server.properties'));
    $is('save', 200, $ask($full, 'PUT', '/file', $mc + ['hash' => $hash, 'values' => $values]));
    $is('ago', true, $json('saved_ago') !== null && $json('saved_ago') < 30);
    $new = $read('/server.properties');
    $is('two lines', 2, count(array_diff_assoc(preg_split('/\R/', $new), preg_split('/\R/', $props))));
    $is('conflict', 409, $ask($full, 'PUT', '/file', $mc + ['hash' => $hash, 'values' => $values]));
    $is('conflict said', 'changed', $json('stop'));
    $hash = hash('sha256', $new);
    $is('versions', 200, $ask($viewer, 'GET', '/versions', $mc));
    $is('one version', 1, count($json('versions')));
    $id = $json('versions.0.id');
    $is('version', 200, $ask($viewer, 'GET', "/versions/$id", $mc));
    $is('version of another file', 404, $ask($viewer, 'GET', "/versions/$id", ['game' => 'spigot', 'path' => 'spigot.yml']));
    $is('stored in secret', false, str_contains((string) Version::query()->whereKey($id)->toBase()->value('body'), 'motd'));
    $is('back old hash', 409, $ask($full, 'POST', "/versions/$id/back", $mc + ['hash' => 'x']));
    $is('back', 200, $ask($full, 'POST', "/versions/$id/back", $mc + ['hash' => $hash]));
    $is('same bytes', $props, $read('/server.properties'));
    $hash = hash('sha256', $props);

    // Secrets: only that there is one, until somebody asks.
    $field = fn (string $key): ?array => collect($json('groups'))->flatMap(fn ($group) => $group['fields'])->firstWhere('key', $key);
    $is('file for secrets', 200, $ask($viewer, 'GET', '/file', $mc));
    $hash = $json('hash');
    $is('a secret is set', [true, false], [$field('rcon.password')['set'] ?? null, array_key_exists('value', $field('rcon.password'))]);
    $shows = fn (): int => $server->activity()->where('event', 'server:config.show')->count();
    $is('show', [200, 'long-and-secret'], [$ask($viewer, 'POST', '/secret', $mc + ['key' => 'rcon.password']), $json('value')]);
    $is('showing is logged', 1, $shows());
    foreach ([[null, 401], [$stranger, 404], [$plain, 403]] as [$user, $want]) {
        $is("show, $want", $want, $ask($user, 'POST', '/secret', $mc + ['key' => 'rcon.password']));
        $is("no value, $want", null, $json('value'));
    }
    Subuser::query()->where(['user_id' => $half->id, 'server_id' => $server->id])->update(['permissions' => json_encode(['websocket.connect', 'file.read', 'ext.config.view', 'ext.config.change'])]);
    $is('show needs the right to read files', 403, $ask($half, 'POST', '/secret', $mc + ['key' => 'rcon.password']));
    foreach (['motd', 'nothing', '', null, ['rcon.password']] as $n => $key) {
        $is("no secret $n", 404, $ask($viewer, 'POST', '/secret', $mc + ['key' => $key]));
    }
    $is('a secret of another file', 404, $ask($viewer, 'POST', '/secret', ['game' => 'minecraft-java', 'path' => '.env', 'key' => 'rcon.password']));
    $is('only shown ones are logged', 1, $shows());
    $secret = $mc + ['values' => $list(['rcon.password' => 'brand-new-one'])];
    $is('compare a secret', 200, $ask($full, 'POST', '/compare', $secret));
    $is('compare is masked', [['key' => 'rcon.password', 'before' => '••••••', 'after' => '••••••']], $json('changes'));
    $is('the line is masked', ['rcon.password=••••••'], $json('lines.0.before'));
    $is('taking it away', [200, ''], [$ask($full, 'POST', '/compare', $mc + ['values' => $list(['rcon.password' => ''])]), $json('changes.0.after')]);
    $is('save a secret', 200, $ask($full, 'PUT', '/file', $secret + ['hash' => $hash]));
    $is('secret saved', true, str_contains($read('/server.properties'), 'rcon.password=brand-new-one'));
    $hash = $json('hash');
    $ask($viewer, 'GET', '/versions', $mc);
    $id = $json('versions.0.id');
    $is('version with a secret', 200, $ask($viewer, 'GET', "/versions/$id", $mc));
    $is('version is masked', 1, count($json('lines')));
    $is('back to the old secret', 200, $ask($full, 'POST', "/versions/$id/back", $mc + ['hash' => $hash]));
    $is('old secret', $props, $read('/server.properties'));
    foreach (['server-icon.png', '../server.properties', 'eula.txt', null] as $n => $path) {
        $is("versions of an unknown path $n", 404, $ask($full, 'GET', '/versions', ['game' => 'minecraft-java', 'path' => $path]));
    }
    $is('versions of an unknown game', 404, $ask($full, 'GET', '/versions', ['game' => 'nothing', 'path' => 'server.properties']));
    $is('versions without right', 403, $ask($half, 'GET', '/versions', $mc));
    $hash = hash('sha256', $props);

    // Only so many versions stay.
    $settings->setMany(['keep' => 2]);
    foreach (['easy', 'hard', 'normal', 'peaceful'] as $value) {
        $is("round $value", 200, $ask($full, 'PUT', '/file', $mc + ['hash' => $json('hash') ?? $hash, 'values' => $list(['difficulty' => $value])]));
    }
    $is('kept', 2, Version::query()->where('server_id', $server->id)->count());

    // Locks of the owner.
    foreach ([null, $full] as $user) {
        foreach ([['GET', ''], ['POST', '/games'], ['GET', '/games/rust'], ['DELETE', '/games/rust'], ['PUT', '/locks']] as [$method, $path]) {
            $is("owner $method $path", $user ? 403 : 401, $own($user, $method, $path));
        }
    }
    foreach ([[], ['locks' => 'x'], ['locks' => [['game' => 'x']]], ['locks' => [['game' => 'minecraft-java', 'key' => ['x'], 'reason' => '']]]] as $n => $body) {
        $is("wrong locks $n", 422, $own($admin, 'PUT', '/locks', $body));
    }
    $is('lock', 200, $own($admin, 'PUT', '/locks', ['locks' => [['game' => 'minecraft-java', 'key' => 'difficulty', 'reason' => 'Part of the plan']]]));
    $ask($full, 'GET', '/file', $mc);
    $hash = $json('hash');
    $locked = collect($json('groups'))->flatMap(fn ($group) => $group['fields'])->firstWhere('key', 'difficulty');
    $is('lock shown', ['by' => 'owner', 'reason' => 'Part of the plan'], $locked['lock'] ?? null);
    $is('locked', 403, $ask($full, 'PUT', '/file', $mc + ['hash' => $hash, 'values' => $list(['difficulty' => 'hard'])]));
    $is('locked with other letters', true, $ask($full, 'PUT', '/file', $mc + ['hash' => $hash, 'values' => $list(['DIFFICULTY' => 'hard'])]) >= 400);
    $is('others still go', 200, $ask($full, 'PUT', '/file', $mc + ['hash' => $hash, 'values' => $list(['pvp' => 'false'])]));
    $hash = $json('hash');
    $oldest = Version::query()->where('server_id', $server->id)->orderBy('id')->value('id');
    $now = $read('/server.properties');
    $ask($full, 'POST', "/versions/$oldest/back", $mc + ['hash' => $hash]);
    preg_match('/^difficulty=.*/m', $now, $a);
    preg_match('/^difficulty=.*/m', $read('/server.properties'), $b);
    $is('going back leaves the lock', $a, $b);
    $ask($admin, 'GET', '/file', $mc);
    $is('administrator may', 200, $ask($admin, 'PUT', '/file', $mc + ['hash' => $json('hash'), 'values' => $list(['difficulty' => 'hard'])]));
    $own($admin, 'PUT', '/locks', ['locks' => []]);

    // Descriptions of the owner.
    foreach (['{', '[]', '{"id":"my-game"}', '"x"'] as $n => $text) {
        $is("wrong game $n", 422, $own($admin, 'POST', '/games', ['text' => $text]));
        $is("problems $n", true, count($json('problems') ?? []) > 0);
    }
    $is('no text', 422, $own($admin, 'POST', '/games', []));
    $game = ['id' => 'conff-test', 'game' => 'Test', 'name' => 'Own file', 'paths' => ['own.json'], 'format' => 'json', 'groups' => [['name' => 'All', 'fields' => ['slots' => ['name' => 'Players', 'kind' => 'int', 'min' => 1, 'max' => 9]]]]];
    $is('add', 200, $own($admin, 'POST', '/games', ['text' => json_encode($game)]));
    $write('/own.json', "{\n\t\"slots\": 4, \"other\": [1,2]\n}\n");
    $mine = ['game' => 'conff-test', 'path' => 'own.json'];
    $is('own form', 200, $ask($full, 'GET', '/file', $mine));
    $is('own save', 200, $ask($full, 'PUT', '/file', $mine + ['hash' => $json('hash'), 'values' => $list(['slots' => '7'])]));
    $is('own bytes', "{\n\t\"slots\": 7, \"other\": [1,2]\n}\n", $read('/own.json'));
    $is('download', 200, $own($admin, 'GET', '/games/conff-test'));
    $is('built in stays', 404, $own($admin, 'DELETE', '/games/rust'));
    $is('remove', 200, $own($admin, 'DELETE', '/games/conff-test'));
    $is('gone', 404, $ask($full, 'GET', '/file', $mine));

    // A file that is broken, one that cannot be kept.
    $write('/server-settings.json', '{"name": "x", "max_players": ');
    $is('broken', 422, $ask($full, 'GET', '/file', ['game' => 'factorio', 'path' => 'server-settings.json']));
    $is('broken said', 'broken', $json('stop'));
    // Written by an old Windows editor: not UTF-8, and still nothing else may change.
    $write('/server.properties', "motd=Caf\xe9 d'\xe9t\xe9\r\n# \xff\xfe\r\npvp=true\r\n");
    $is('old letters', 200, $ask($full, 'GET', '/file', $mc));
    $is('old letters save', 200, $ask($full, 'PUT', '/file', $mc + ['hash' => $json('hash'), 'values' => $list(['pvp' => 'false'])]));
    $is('old letters stay', "motd=Caf\xe9 d'\xe9t\xe9\r\n# \xff\xfe\r\npvp=false\r\n", $read('/server.properties'));
    $write('/server.properties', "motd=a\0b\n");
    $is('no text at all', 422, $ask($full, 'GET', '/file', $mc));

    // A text of several lines keeps them, any other gets none.
    $write('/spigot.yml', "messages:\n  server-full: \"Full!\\nCome back later\"\n  whitelist: Not on the list\n");
    $yml = ['game' => 'spigot', 'path' => 'spigot.yml'];
    $ask($full, 'GET', '/file', $yml);
    $hash = $json('hash');
    $is('no new line where none was', 422, $ask($full, 'PUT', '/file', $yml + ['hash' => $hash, 'values' => $list(['messages.whitelist' => "a\nb: c"])]));
    $is('several lines', 200, $ask($full, 'PUT', '/file', $yml + ['hash' => $hash, 'values' => $list(['messages.server-full' => "Full!\nTry at nine"])]));
    $is('several lines written', "messages:\n  server-full: \"Full!\\nTry at nine\"\n  whitelist: Not on the list\n", $read('/spigot.yml'));

    // The icon.
    $picture = function (int $x, int $y): UploadedFile {
        $image = imagecreatetruecolor($x, $y);
        imagefill($image, 0, 0, imagecolorallocate($image, 40, 120, 90));
        imagepng($image, $file = tempnam('/tmp', 'conff'));

        return new UploadedFile($file, 'a.png', 'image/png', null, true);
    };
    $is('no icon', null, $ask($full, 'GET', '/icon') === 200 ? $json('icon') : 'x');
    $is('icon', 200, $ask($full, 'POST', '/icon', [], ['picture' => $picture(300, 120)]));
    $is('64', [64, 64], array_slice(getimagesizefromstring($read('/server-icon.png')), 0, 2));
    $first = $json('icon');
    $is('second icon', 200, $ask($full, 'POST', '/icon', [], ['picture' => $picture(20, 90)]));
    $is('old icon without right', 403, $ask($full, 'POST', '/icon/back'));
    $is('drop without right', 403, $ask($full, 'DELETE', '/icon'));
    $is('old icon', 200, $ask($admin, 'POST', '/icon/back'));
    $is('the first again', $first, $json('icon'));
    $is('drop', 200, $ask($admin, 'DELETE', '/icon'));
    $is('dropped', null, $json('icon'));
    file_put_contents('/tmp/conff.txt', '<?php echo 1;');
    $is('no picture', 422, $ask($full, 'POST', '/icon', [], ['picture' => new UploadedFile('/tmp/conff.txt', 'a.png', 'image/png', null, true)]));
    $is('huge picture', 422, $ask($full, 'POST', '/icon', [], ['picture' => $picture(3200, 10)]));

    // What the panel writes at every start stays as it is when somebody goes back, for administrators too.
    $write('/server.properties', $props);
    $ask($admin, 'GET', '/file', $mc);
    $is('two changes', 200, $ask($admin, 'PUT', '/file', $mc + ['hash' => $json('hash'), 'values' => $list(['server-port' => '26001', 'difficulty' => 'hard'])]));
    $hash = $json('hash');
    $writes = $egg->replicate(['uuid'])->forceFill(['uuid' => (string) Str::uuid(), 'name' => 'Writes conff test', 'config_files' => json_encode(['server.properties' => ['parser' => 'properties', 'find' => ['server-port' => '{{server.allocations.default.port}}', 'server-ip' => '0.0.0.0', 'not-there' => 'x']]])]);
    $writes->save();
    $server->forceFill(['egg_id' => $writes->id])->save();
    $id = Version::query()->where('server_id', $server->id)->latest('id')->value('id');
    $ask($admin, 'GET', '/file', $mc);
    $is('the panel holds the port', 'panel', $field('server-port')['lock']['by'] ?? null);
    $ask($admin, 'GET', "/versions/$id", $mc);
    $is('the look at it leaves the port out', false, str_contains(json_encode($json('lines')), 'server-port'));
    $is('back with a panel lock', 200, $ask($admin, 'POST', "/versions/$id/back", $mc + ['hash' => $hash]));
    $text = $read('/server.properties');
    $is('the port stays, the rest goes back', [true, false], [str_contains($text, 'server-port=26001'), str_contains($text, 'difficulty=hard')]);

    // A game without a file: its start options.
    $valheim = $egg->replicate(['uuid'])->forceFill(['uuid' => (string) Str::uuid(), 'name' => 'Valheim conff test']);
    $valheim->save();
    foreach ([['SERVER_NAME', 'Old name', true, 'required|string|max:60'], ['PASSWORD', 'secret12', true, 'required|string|min:5'], ['PUBLIC_SERVER', '1', false, 'required|boolean']] as [$key, $value, $edit, $rule]) {
        $valheim->variables()->forceCreate(['name' => $key, 'description' => '', 'env_variable' => $key, 'default_value' => $value, 'user_viewable' => true, 'user_editable' => $edit, 'rules' => $rule]);
    }
    $server->forceFill(['egg_id' => $valheim->id])->save();
    $server = $server->fresh();
    $start = ['game' => 'valheim', 'path' => ''];
    $is('start options', 200, $ask($full, 'GET', '/file', $start));
    $is('start secret is set', [true, false], [$field('PASSWORD')['set'] ?? null, array_key_exists('value', $field('PASSWORD'))]);
    $is('show a start secret', [200, 'secret12'], [$ask($full, 'POST', '/secret', $start + ['key' => 'PASSWORD']), $json('value')]);
    $is('show it without right', 403, $ask($viewer, 'POST', '/secret', $start + ['key' => 'PASSWORD']));
    $is('compare a start secret', 200, $ask($full, 'POST', '/compare', $start + ['values' => $list(['PASSWORD' => 'secret34'])]));
    $is('compared', ['before' => '••••••', 'after' => '••••••'], array_diff_key($json('changes.0'), ['key' => 0]));
    $is('compare what the egg refuses', 422, $ask($full, 'POST', '/compare', $start + ['values' => $list(['PASSWORD' => 'abc'])]));
    $is('start without right', 403, $ask($viewer, 'GET', '/file', $start));
    $ask($full, 'GET', '/file', $start);
    $is('short password', 422, $ask($full, 'PUT', '/file', $start + ['hash' => $json('hash'), 'values' => $list(['PASSWORD' => 'abc'])]));
    $ask($full, 'GET', '/file', $start);
    $hash = $json('hash');
    $is('fixed', true, $ask($full, 'PUT', '/file', $start + ['hash' => $hash, 'values' => $list(['PUBLIC_SERVER' => 'false'])]) >= 400);
    $is('start save', 200, $ask($full, 'PUT', '/file', $start + ['hash' => $hash, 'values' => $list(['SERVER_NAME' => 'Midgard evenings'])]));
    $is('start saved', 'Midgard evenings', $server->variables()->where('env_variable', 'SERVER_NAME')->first()?->server_value);

    $hash = $json('hash');
    $is('save a start secret', 200, $ask($full, 'PUT', '/file', $start + ['hash' => $hash, 'values' => $list(['PASSWORD' => 'secret34'])]));
    $hash = $json('hash');
    $ask($full, 'GET', '/versions', $start);
    $id = $json('versions.0.id');
    $is('start version', 200, $ask($full, 'GET', "/versions/$id", $start));
    $is('start version is masked', [['key' => 'PASSWORD', 'before' => '••••••', 'after' => '••••••']], $json('changes'));
    $is('start back', 200, $ask($full, 'POST', "/versions/$id/back", $start + ['hash' => $hash]));
    $is('start is back', 'secret12', $server->variables()->where('env_variable', 'PASSWORD')->first()?->server_value);
    $is('no answer told a secret', 0, $told);

    $log = $server->activity()->where('event', 'like', 'server:config.%')->pluck('event')->unique()->sort()->values()->all();
    $is('activity', ['server:config.back', 'server:config.change', 'server:config.icon', 'server:config.show'], $log);
    $is('no secret in the log', 0, preg_match('/secret12|secret34|long-and|brand-new/', $server->activity()->where('event', 'like', 'server:config.%')->pluck('properties')->toJson()));
} finally {
    $own($admin, 'PUT', '/locks', ['locks' => $before]);
    Game::query()->where('key', 'conff-test')->delete();
    $keep === null ? $settings->forget('keep') : $settings->setMany(['keep' => $keep]);
    $id = $server->id;
    $server->forceFill(['egg_id' => $egg->id])->save();
    app(DeletesServers::class)->withForce()->delete($server->fresh());
    $valheim?->variables()->delete();
    $valheim?->delete();
    $writes?->delete();
    User::query()->where('username', 'like', 'conff-%')->delete();
    array_map(unlink(...), glob('/tmp/conff*') ?: []);
}
$is('rows went with the server', 0, Version::query()->where('server_id', $id)->count());
echo "$asked asked, $wrong wrong\n";
exit($wrong ? 1 : 0);
