<?php

// The descriptions in games/: right, translated, and every setting of them can be written into a file. Runs inside units.php.
declare(strict_types=1);

use Config\Description;
use Config\Document;
use Config\Form;
use Config\Formats\Format;
use Config\Refused;
use Config\Words;

$games = [];
$texts = [];
foreach (glob(__DIR__.'/../games/*.json') as $file) {
    $body = json_decode(file_get_contents($file), true);
    $id = basename($file, '.json');
    $is("$id is right", [], Description::problems($body));
    $is("$id is called like its file", $id, $body['id']);
    $games[$id] = new Description($body);
    $texts = [...$texts, $body['name'], $body['about'] ?? null];
    foreach ($body['groups'] as $group) {
        $texts[] = $group['name'];
        foreach ($group['fields'] as $field) {
            $texts = [...$texts, $field['name'] ?? null, $field['help'] ?? null, ...array_values($field['choices'] ?? [])];
        }
    }
    foreach ($body['sets'] ?? [] as $set) {
        $texts = [...$texts, $set['name'], $set['about']];
    }
}
$texts = array_unique(array_filter($texts));

// Names and words that are the same everywhere.
$same = ['Deutsch', 'Italiano', 'English', 'Polski', 'Français', 'Español', 'Português', 'Русский', '中文', 'Eigencraft', 'Alternate Current', 'OneSync', 'JSON', 'deflate', 'lz4', 'none', 'match', 'Hardcore', 'HAProxy protocol', 'Server', 'Redstone', 'Mods', 'Text', 'Legacy', 'Axolotls'];
foreach (array_diff(Description::LANGUAGES, ['en']) as $language) {
    $words = json_decode(file_get_contents(__DIR__."/../games/words/$language.json"), true);
    $is("$language has every text", [], array_values(array_diff($texts, array_keys($words), $same)));
    $is("$language has no text too many", [], array_values(array_diff(array_keys($words), $texts)));
    $is("$language has no empty text", [], array_keys(array_filter($words, fn (string $one): bool => trim($one) === '')));
}
$is('words fall back to English', 'Not there', (new Words('de'))->say('Not there'));
$is('own words', ['Hallo', 'Hi'], [(new Words('de'))->say(['en' => 'Hi', 'de' => 'Hallo']), (new Words('ru'))->say(['en' => 'Hi', 'de' => 'Hallo'])]);

$empty = ['json' => "{\n}\n", 'palworld' => "[/Script/Pal.PalGameWorldSettings]\nOptionSettings=(Difficulty=None,DayTimeSpeedRate=1.000000,DeathPenalty=All,bIsPvP=False,ServerName=\"Default Palworld Server\")\n"];
$answers = function (Description $game, bool $second): array {
    $all = [];
    foreach ($game->fields as $key => $field) {
        $low = (string) ($field['min'] ?? 1);
        $all[$key] = match ($field['kind']) {
            'switch' => $second ? 'false' : 'true',
            'int', 'number' => $second ? (string) ($field['max'] ?? (int) $low + 7) : $low,
            'choice' => (string) ($second ? array_key_last($field['choices']) : array_key_first($field['choices'])),
            'list' => $second ? ['one'] : ['one', isset($game->all['tuple']) ? 'two' : 'two words'],
            'motd' => $second ? 'plain' : "§6Gold\n§lline two",
            default => match (true) {
                ! isset($field['pattern']) => $second ? 'x' : 'Ünï "quoted" \\ # ; = , ) text',
                default => array_values(array_filter(['eu', '12h', '0.0.0.0:25565', str_repeat('a', 40), 'Plain name', ''], fn (string $one): bool => preg_match(Description::pattern($field['pattern']), $one) === 1))[0],
            },
        };
    }

    return $all;
};
foreach ($games as $id => $game) {
    if ($game->startup()) {
        continue;
    }
    foreach ($game->all['paths'] as $path) {
        $is("$id covers its path", true, $game->covers(str_replace('*', 'my server', $path)));
        $is("$id covers nothing above", false, $game->covers('../'.$path) || $game->covers(str_replace('*', '..', $path).'/..') || $game->covers(str_replace('*', 'a/b', $path).'x'));
    }
    $document = Document::open($empty[$id] ?? $empty[$game->all['format']] ?? '', $game->format());
    foreach ([false, true, false] as $second) {
        foreach ($answers($game, $second) as $key => $answer) {
            $problem = $why(function () use (&$document, $game, $key, $answer, $is, $id) {
                $form = new Form($game, $document->sheet);
                $changes = $form->changes([$key => $answer]);
                $document = $document->with($changes);
                $is("$id $key stays", [], (new Form($game, $document->sheet))->changes([$key => $answer]));
            });
            // Some formats have no way to write a quote inside a text. Then they say so.
            if ($problem !== 'done' && is_string($answer) && str_contains($answer, 'quoted')) {
                $is("$id $key refuses for a reason", true, in_array($problem, ['quotes', 'characters'], true));
                $problem = $why(function () use (&$document, $game, $key) {
                    $document = $document->with((new Form($game, $document->sheet))->changes([$key => 'Ünï text']));
                });
            }
            $is("$id $key can be written ".json_encode($answer), 'done', $problem);
        }
    }
    $shown = (new Form($game, $document->sheet))->shown(new Words('ar'));
    $id === 'palworld' || $is("$id shows no strangers", [], array_values(array_filter(array_column($shown['groups'], 'name'), is_null(...))));
    foreach ($game->all['sets'] ?? [] as $set) {
        $form = new Form($game, $document->sheet);
        $is("$id set $set[name]", true, count($document->with($form->changes($set['values']))->sheet->entries) === count($document->sheet->entries));
    }
}

// Real-looking files with their description: nothing is lost, unknown settings are there, wrong answers are refused.
$form = fn (string $id, string $file, array $locks = []): Form => new Form($games[$id], Document::open(file_get_contents(__DIR__."/files/$file"), $games[$id]->format())->sheet, $locks);
foreach (['minecraft-java' => 'server.properties', 'minecraft-bedrock' => 'bedrock.properties', 'palworld' => 'palworld.ini', 'ark-settings' => 'GameUserSettings.ini', 'factorio' => 'factorio.json', 'spigot' => 'spigot.yml', 'velocity' => 'velocity.toml', 'rust' => 'rust.cfg', 'fivem' => 'fivem.cfg'] as $id => $file) {
    $document = Document::open(file_get_contents(__DIR__."/files/$file"), $games[$id]->format());
    $one = new Form($games[$id], $document->sheet);
    $shown = $one->shown(new Words('en'));
    $fields = array_merge(...array_column($shown['groups'], 'fields'));
    $there = array_filter($fields, fn (array $field): bool => array_key_exists('value', $field) || isset($field['set']));
    $is("$file: every setting is on the page", true, count($there) + count(array_filter(array_keys($document->sheet->entries), fn ($key): bool => str_contains((string) $key, '_comment'))) === count($document->sheet->entries));
    $is("$file: the same answers change nothing", [], $one->changes(array_column(array_filter($there, fn (array $field): bool => array_key_exists('value', $field) && ! isset($field['closed'])), 'value', 'key')));
}
// Zrzur is the only messenger we name: a game's own settings for another one are not on the page, and saving leaves their lines as they are.
$zomboid = "PublicName=Mine\nDiscordEnable=true\nDiscordToken=keep-me\nDiscordChannelID=42\nMaxPlayers=16\n";
$document = Document::open($zomboid, $games['project-zomboid']->format());
$one = new Form($games['project-zomboid'], $document->sheet);
$page = (string) json_encode([$one->shown(new Words('en')), $one->shown(new Words('de'))]);
$is('no settings of another messenger on the page', [false, true], [stripos($page, 'discord') !== false || str_contains($page, 'keep-me'), str_contains($page, 'PublicName')]);
$is('saving another setting keeps their lines', str_replace('MaxPlayers=16', 'MaxPlayers=20', $zomboid), $document->with($one->changes(['MaxPlayers' => '20']))->bytes());
$java = $form('minecraft-java', 'server.properties', ['max-players' => ['by' => 'owner', 'reason' => 'Paid slots']]);
foreach ([
    ['max-players', '50', 'locked'], ['server-port', '70000', 'range'], ['server-port', '1; op me', 'number'], ['difficulty', 'brutal', 'value'], ['pvp', 'maybe', 'value'],
    ['level-name', '', 'empty'], ['level-name', "world\nop-permission-level=4", 'characters'], ['motd', "a\nb\nc", 'characters'], ['resource-pack-sha1', 'zz', 'pattern'],
    ['not-a-key', '1', 'gone'], ['gamemode', ['survival'], 'value'], ['motd', null, 'value'], ['motd', str_repeat('x', 3000), 'long'],
] as [$key, $answer, $want]) {
    $is("$key ".json_encode($answer), $want, $why(fn () => $java->changes([$key => $answer])));
}
$is('a locked setting that stays the same is fine', [], $java->changes(['max-players' => $java->shown(new Words('en'))['groups'][0]['fields'][1]['value']]));
$secret = fn (string $text): array => [$one = new Form($games['minecraft-java'], ($document = Document::open($text, $games['minecraft-java']->format()))->sheet), $document, (string) json_encode($one->shown(new Words('en')))];
[$one, $document, $shown] = $secret("rcon.password=pw-1\nmotd=x\nrcon.password=pw-2\nplugin-token=pw-3\n");
$is('no secret on the page', 0, preg_match('/pw-\d/', $shown));
$is('no secret in the lines', 0, preg_match('/pw-\d/', $document->masked($one->secrets(), '••', Document::open('', $games['minecraft-java']->format()))));
$is('a guessed secret can be shown', 'pw-3', $one->reveal('plugin-token'));
$is('a secret changed', [['key' => 'plugin-token', 'before' => '••••••', 'after' => '••••••'], ['key' => 'motd', 'before' => 'x', 'after' => 'y']], $one->listed(['plugin-token' => 'other', 'motd' => 'y']));
$is('secrets are known', true, in_array('rcon.password', $java->secrets(), true));

// What an owner uploads.
$good = ['id' => 'my-game', 'game' => 'My game', 'name' => ['en' => 'Settings', 'de' => 'Einstellungen'], 'paths' => ['cfg/*/game.ini'], 'format' => 'ini', 'groups' => [['name' => 'Server', 'fields' => ['[Server]Name' => ['kind' => 'text', 'name' => 'Name'], '[Server]Slots' => ['kind' => 'int', 'min' => 1, 'max' => 32, 'default' => '16']]]]];
$is('a small description', [], Description::problems($good));
preg_match('/```json\n(.*?)```/s', file_get_contents(dirname(__DIR__).'/README.md'), $example);
$is('the example of the README', [], Description::problems(json_decode($example[1], true)));
$bad = function (string $at, mixed $value) use ($good): array {
    data_set($good, $at, $value);

    return array_map(fn (array $one): string => $one['at'].': '.$one['why'], Description::problems($good));
};
foreach ([
    ['id', '../x', 'id: id'], ['paths', ['../etc/passwd'], 'paths.0: path'], ['paths', ['/etc/passwd'], 'paths.0: path'], ['paths', ['a/../../b'], 'paths.0: path'], ['paths', [], 'paths: list'], ['format', 'php', 'format: format'],
    ['script', 'x', 'script: unknown'], ['template', '../x', 'template: path'], ['name', ['de' => 'x'], 'name: text'], ['name', ['en' => 'x', 'xx' => 'y'], 'name: text'], ['sources', ['javascript:alert(1)'], 'sources.0: text'],
    ['groups.0.fields.a', ['kind' => 'code'], 'groups.0.fields.a.kind: kind'], ['groups.0.fields.a', ['kind' => 'text', 'pattern' => '(('], 'groups.0.fields.a.pattern: pattern'], ['groups.0.fields.a', ['kind' => 'int', 'default' => 'x'], 'groups.0.fields.a.default: value'],
    ['groups.0.fields.a', ['kind' => 'choice'], 'groups.0.fields.a.choices: choices'], ['groups.0.fields.a', 'x', 'groups.0.fields.a: object'], ['groups', 'x', 'groups: list'], ['sets', [['name' => 'a', 'about' => 'b', 'values' => ['nope' => '1']]], 'sets.0.values.nope: key'],
    ['sets', [['name' => 'a', 'about' => 'b', 'values' => ['[Server]Slots' => 'many']]], 'sets.0.values.[Server]Slots: value'],
] as [$at, $value, $want]) {
    $is("description $at ".json_encode($value), [$want], $bad($at, $value));
}
foreach ([null, 'x', 5, [], [1, 2], ['id' => []], ['groups' => [[]]], ['groups' => [['fields' => [[]]]]], ['format' => []], ['sets' => [['values' => ['a' => []]]]], ['paths' => [[]]], ['ways' => ['a' => []]]] as $odd) {
    $is('odd description '.json_encode($odd), true, Description::problems($odd) !== []);
}
echo count($games), ' descriptions, ', count($texts), " texts\n";
