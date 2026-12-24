<?php

// A file or folder that was deleted underneath. Wings 1.13 answers that with a plain 500, not with a 404. The node is played by the test.
// Inside a panel: php gone.php   (nothing is written, no server is asked)
declare(strict_types=1);

use Config\Refused;
use Config\ServerFiles;
use Illuminate\Support\Facades\Http;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
spl_autoload_register(function (string $class): void {
    if (str_starts_with($class, 'Config\\')) {
        require dirname(__DIR__).'/php/'.str_replace('\\', '/', substr($class, 7)).'.php';
    }
}, prepend: true);

$node = Node::query()->firstOrFail();
$server = (new Server)->forceFill(['uuid' => '00000000-0000-4000-8000-000000000001']);
$server->setRelation('node', $node);

$there = [];
Http::fake(function ($request) use (&$there) {
    parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
    if (str_contains($request->url(), 'list-directory')) {
        $list = $there[trim($query['directory'] ?? '', '/')] ?? null;

        return $list === null ? Http::response(['error' => 'An unexpected error was encountered'], 500)
            : Http::response(json_encode(array_map(fn (string $name): array => ['name' => rtrim($name, '/'), 'file' => ! str_ends_with($name, '/')], $list)));
    }

    return Http::response(['error' => 'An unexpected error was encountered'], 500);
});

$wrong = $asked = 0;
$is = function (string $what, mixed $want, mixed $got) use (&$wrong, &$asked): void {
    $asked++;
    if ($want !== $got) {
        $wrong++;
        echo "WRONG $what: wanted ", json_encode($want), ', got ', json_encode($got), "\n";
    }
};
$said = function (Closure $do): mixed {
    try {
        return $do();
    } catch (Refused $no) {
        return "$no->why $no->status";
    } catch (DaemonConnectionException) {
        return 'node trouble';
    }
};

$there = ['' => ['server.jar', 'config/'], 'config' => []];
$is('a deleted file is gone', 'gone 404', $said(fn () => (new ServerFiles($server))->read('server.properties')));
$is('a file in a deleted folder is gone', 'gone 404', $said(fn () => (new ServerFiles($server))->read('plugins/x/config.yml')));
$there[''][] = 'server.properties';
$is('a file that is there and cannot be read stays a fault of the node', 'node trouble', $said(fn () => (new ServerFiles($server))->read('server.properties')));
$files = new ServerFiles($server);
$is('a file listed a moment ago and deleted since', 'gone 404', $said(function () use ($files, &$there) {
    $files->has('server.properties');
    $there[''] = ['server.jar'];

    return $files->read('server.properties');
}));
$there = ['' => ['config/']];
$files = new ServerFiles($server);
$is('a folder deleted between two looks is empty', [], $said(function () use ($files, &$there) {
    $files->like(['config'], folders: true);
    $there = ['' => []];

    return $files->like(['config/*.yml']);
}));
$there = ['' => ['config/']];
$is('a folder that is there and cannot be listed stays a fault of the node', 'node trouble', $said(fn () => (new ServerFiles($server))->like(['config/*.yml'])));

echo $wrong ? "$wrong of $asked WRONG\n" : "$asked right\n";
exit($wrong ? 1 : 0);
