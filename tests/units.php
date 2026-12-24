<?php

// Everything that reads, writes or calculates, without a panel.
// docker run --rm -v <this folder's parent>:/x --entrypoint php ghcr.io/pterodactyl/panel:v2.0.0 /x/tests/units.php [seed]
declare(strict_types=1);

use Config\Document;
use Config\Formats\Format;
use Config\Lines;
use Config\Refused;
use Symfony\Component\Yaml\Yaml as Other;

require '/app/vendor/autoload.php';
spl_autoload_register(function (string $class): void {
    if (str_starts_with($class, 'Config\\')) {
        require __DIR__.'/../php/'.str_replace('\\', '/', substr($class, 7)).'.php';
    }
});

$wrong = $asked = 0;
$is = function (string $what, mixed $want, mixed $got) use (&$wrong, &$asked): void {
    $asked++;
    if ($want !== $got && $wrong++ < 40) {
        echo "WRONG $what\n  wanted ", json_encode($want), "\n  got    ", json_encode($got), "\n";
    }
};
$why = function (callable $do): string {
    try {
        $do();

        return 'done';
    } catch (Refused $problem) {
        return $problem->why;
    }
};
$file = fn (string $name): string => (string) file_get_contents(__DIR__."/files/$name");
$open = fn (string $text, string $format, array $options = []): Document => Document::open($text, Format::named($format, $options));
$to = fn (string|array $value, string $type = 'text'): array => ['value' => $value, 'type' => $type];
$values = function (Document $document): array {
    return array_map(fn ($entry) => $entry->value, $document->sheet->entries);
};

// ---------- the files, each read, given back, and changed ----------
$tuple = ['tuple' => 'OptionSettings'];
$files = [
    ['server.properties', 'properties', [], [
        'level-type' => 'minecraft:normal', 'motd' => "§6Oak Valley §r• friends\n§7Season 3", 'resource-pack' => 'https://example.org/pack.zip',
        'view-distance' => '10', 'white-list' => 'true', 'my-plugin.long' => 'one,two,three', 'empty' => '', 'alone' => '', 'generator-settings' => '{}',
    ]],
    ['bedrock.properties', 'ini', ['comments' => 'below'], ['server-name' => 'Dedicated Server', 'server-portv6' => '19133']],
    ['palworld.ini', 'ini', $tuple, [
        'DeathPenalty' => 'All', 'ServerName' => 'Default, Palworld (Server)', 'ServerDescription' => '', 'CrossplayPlatforms' => ['Steam', 'Xbox', 'PS5', 'Mac'],
        'DenyTechnologyList' => ['PALBOX', 'RepairBench'], 'BanListURL' => 'https://example.org/ban=list.txt',
    ]],
    ['GameUserSettings.ini', 'ini', ['caseless' => true], ['[ServerSettings]serverPVE' => 'True', '[SessionSettings]SessionName' => 'Our Island = the best; really', '[ServerSettings]ServerPassword' => '']],
    ['factorio.json', 'json', [], ['name' => 'Iron "and" copper', 'tags' => ['game', 'tags'], 'visibility.public' => 'true', 'admins' => ['maria', 'jonas'], 'big' => '123456789012345678901234567890']],
    ['spigot.yml', 'yaml', [], [
        'settings.attribute.maxHealth.max' => '1024.0', 'messages.server-full' => "The server is full!\nCome back later", 'commands.spam-exclusions' => ['/skill', '/tell: me'],
        'commands.replace-commands' => [], 'world-settings.default."quoted.key"' => "it's", 'world-settings.default.nothing' => '', 'config-version' => '12',
    ]],
    ['velocity.toml', 'toml', [], [
        'motd' => '<#09add3>Our "little" network', 'servers.try' => ['lobby', 'survival'], 'forced-hosts."lobby.example.org"' => ['lobby'], 'advanced.compression-level' => '-1',
        'advanced.ratio' => '0.5', 'rule.#2.name' => 'second',
    ]],
    ['rust.cfg', 'cfg', [], ['server.hostname' => 'Oak Valley | weekly', 'server.url' => 'http://example.org', 'decay.scale' => '0.5', 'server.description' => 'Line one\nLine two']],
    ['fivem.cfg', 'cfg', ['caseless' => true], ['onesync' => 'on', 'tags' => 'default, roleplay', 'sv_maxclients' => '48', 'temp_convar' => 'hey world!']],
];
$nasty = ["a\nb=c", "x\r\nop=1", "\u{2028}", "a\0b", 'a"b', "it's", 'a: b', 'a #b', '# no', '; drop', ' room ', '- x', '[a]', '{a: 1}', 'true', '007', '1e5', 'null', '~', '"', '\\', 'a\\', '§aGrün', '日本語', '😀 ok', '),x=(', "a\tb", '', '&a', '*a', '!a', '%a', '@a', '`a', '|', '>', 'yes', '-', '--', '.5', '0x1F', 'a,b', "\u{85}", '"""', "'''", '//x', 'x // y', '${x}', '#{x}'];
foreach ($files as [$name, $format, $options, $some]) {
    foreach (["\n", "\r\n"] as $eol) {
        $text = str_replace("\n", $eol, $file($name));
        $document = $open($text, $format, $options);
        $is("$name comes back", $text, $document->bytes());
        $is("$name with nothing changed", $text, $document->with([])->bytes());
        foreach ($some as $id => $want) {
            $is("$name $id", $want, $document->sheet->get((string) $id)?->value);
        }
        // Every setting written again as it is, then with other values: nothing else moves, and it says what was asked.
        foreach ($document->sheet->entries as $id => $entry) {
            if ($entry->closed !== null) {
                $is("$name $id is closed", 'closed', $why(fn () => $document->with([$id => $to('x')])));

                continue;
            }
            $type = $entry->type === 'null' ? 'text' : $entry->type;
            $is("$name $id again", $values($document), $values($document->with([$id => $to($entry->value, $type)])));
            foreach ($nasty as $evil) {
                try {
                    $after = $document->with([$id => $entry->type === 'list' ? $to([$evil], 'list') : $to($evil)]);
                } catch (Refused) {
                    $asked++;

                    continue;
                }
                $got = $values($after);
                $is("$name $id nasty ".json_encode($evil), trim($evil), trim(implode(',', (array) $got[$id])));
                unset($got[$id]);
                $is("$name $id nasty others ".json_encode($evil), array_diff_key($values($document), [$id => 0]), $got);
                $lines = Lines::between($text, $after->bytes());
                $is("$name $id nasty place", true, count($lines) <= 1);
                if ($format === 'yaml') {
                    [$a, $b] = [Other::parse($text), Other::parse($after->bytes())];
                    $is("$name $id the other reader ".json_encode($evil), $evil, data_get($b, str_replace('."quoted.key"', '', $id)) === null ? $evil : (is_array($x = data_get($b, $id)) ? implode(',', $x) : (is_scalar($x) ? (string) $x : $evil)));
                    $is("$name the other reader reads the same size", count($a, COUNT_RECURSIVE), count($b, COUNT_RECURSIVE) - (is_array(data_get($a, $id)) ? count(data_get($b, $id) ?? []) - count(data_get($a, $id)) : 0));
                }
                if ($format === 'json') {
                    $is("$name $id php reads it", true, json_decode(preg_replace('~ // on the list~', '', $after->bytes())) !== null);
                }
            }
        }
        $new = $format === 'ini' && $options === ['caseless' => true] ? '[ServerSettings]NewOne' : 'NewOne';
        $after = $document->with([$new => $to('a value')]);
        $is("$name one more", 'a value', $after->sheet->get($new)?->value);
        $is("$name one more changes one place", 1, count(Lines::between($text, $after->bytes())));
        $is("$name keeps its line ends", $eol === "\n" ? 0 : substr_count($after->bytes(), "\n"), substr_count($after->bytes(), "\r\n"));
    }
}

// ---------- how things are written ----------
$props = $open($file('server.properties'), 'properties');
$is('motd', true, str_contains($props->with(['motd' => $to("§aHi: ü\n#2")])->bytes(), 'motd=\u00A7aHi\: \u00FC\n\#2'."\n"));
$is('old latin', 'Grüße', $open("motd=Gr\xFC\xDFe\n", 'properties')->sheet->get('motd')->value);
$is('old latin stays', "motd=Gr\xFC\xDFe\na=2\n", $open("motd=Gr\xFC\xDFe\na=1\n", 'properties')->with(['a' => $to('2')])->bytes());
$is('astral', '😀', $open('a=\uD83D\uDE00', 'properties')->sheet->get('a')->value);
$pal = $open($file('palworld.ini'), 'ini', $tuple);
$is('pal number', true, str_contains($pal->with(['ExpRate' => $to('2.5', 'number')])->bytes(), ',ExpRate=2.5,bIsPvP'));
$is('pal list', true, str_contains($pal->with(['CrossplayPlatforms' => $to(['Steam', 'Mac'], 'list')])->bytes(), '=(Steam,Mac),Deny'));
$is('pal quoted list', true, str_contains($pal->with(['DenyTechnologyList' => $to(['A'], 'list')])->bytes(), '=("A"),Ban'));
$is('pal escape', 'quotes', $why(fn () => $pal->with(['ServerName' => $to('a",AdminPassword="x')])));
$is('pal bare', 'characters', $why(fn () => $pal->with(['ExpRate' => $to('1,bIsPvP=True')])));
$is('pal empty file', 'place', $why(fn () => $open('', 'ini', $tuple)->with(['ExpRate' => $to('1')])));
$is('pal broken', 'broken', $why(fn () => $open('OptionSettings=(A=1', 'ini', $tuple)));
$ark = $open($file('GameUserSettings.ini'), 'ini', ['caseless' => true]);
$is('ark other letters', true, str_contains($ark->with(['[ServerSettings]ServerPVE' => $to('False')])->bytes(), "\nserverPVE=False\n"));
$is('ark twice', 'twice', $ark->sheet->get('[/Script/ShooterGame.ShooterGameUserSettings]LastUsed')->closed);
$is('ark place', true, str_contains($ark->with(['[ServerSettings]Two' => $to('2')])->bytes(), "RCONPort=27020\nTwo=2\n\n[Session"));
$is('ark new group', true, str_ends_with($ark->with(['[New]Two' => $to('2')])->bytes(), "LastUsed=b\n\n[New]\nTwo=2\n"));
$wide = "\xFF\xFE".mb_convert_encoding("[S]\r\nName=Grün\r\n", 'UTF-16LE', 'UTF-8');
$is('wide', "\xFF\xFE".mb_convert_encoding("[S]\r\nName=日本\r\n", 'UTF-16LE', 'UTF-8'), $open($wide, 'ini')->with(['[S]Name' => $to('日本')])->bytes());
$is('mark', "\xEF\xBB\xBFa=2", $open("\xEF\xBB\xBFa=1", 'ini')->with(['a' => $to('2')])->bytes());
$json = $open($file('factorio.json'), 'json');
$is('json list', true, str_contains($json->with(['admins' => $to(['a', 'b', 'c'], 'list')])->bytes(), "\"admins\": [\n    \"a\",\n    \"b\",\n    \"c\"\n  ],"));
$is('json short list', true, str_contains($json->with(['tags' => $to(['x'], 'list')])->bytes(), '"tags": [ "x" ],'));
$is('json into empty', true, str_contains($json->with(['nothing.a' => $to('1', 'number')])->bytes(), "\"nothing\": {\n    \"a\": 1\n  },"));
$is('json number', 'number', $why(fn () => $json->with(['max_players' => $to('012', 'number')])));
$is('json comments', 'on the list', $open("{\n // on the list\n \"a\": 1 }", 'json')->sheet->get('a')->said);
$is('json last comma', '2', $open('{"a": 1,}', 'json')->with(['b' => $to('2', 'number')])->sheet->get('b')->value);
foreach (['', '[]', '{', '{"a":}', '{"a":1 "b":2}', '{"a":01}', "{'a':1}", '{"a":1}x', str_repeat('{"a":', 200).'1'.str_repeat('}', 200)] as $bad) {
    $is("json refuses $bad", 'broken', $why(fn () => $open($bad, 'json')));
}
$yaml = $open($file('spigot.yml'), 'yaml');
$is('yaml list', true, str_contains($yaml->with(['commands.spam-exclusions' => $to(['/a', 'b: c', 'true'], 'list')])->bytes(), "  spam-exclusions:\n  - /a\n  - 'b: c'\n  - 'true'\n  log: true"));
$is('yaml no list', true, str_contains($yaml->with(['commands.spam-exclusions' => $to([], 'list')])->bytes(), "  spam-exclusions: []\n  log: true"));
$is('yaml short list', true, str_contains($yaml->with(['commands.replace-commands' => $to(['a', 'b'], 'list')])->bytes(), 'replace-commands: [a, b]'));
$is('yaml word', true, str_contains($yaml->with(['settings.sample-count' => $to('default', 'word')])->bytes(), 'sample-count: default'));
$is('yaml comment behind', true, str_contains($yaml->with(['messages.server-full' => $to('Full')])->bytes(), 'server-full: "Full" # two lines'));
$is('yaml place', true, str_contains($yaml->with(['settings.attribute.maxHealth.min' => $to('1', 'number')])->bytes(), "      max: 1024.0\n      min: 1\nmessages:"));
$is('yaml place above', true, str_contains($yaml->with(['settings.new' => $to('1', 'number')])->bytes(), "      max: 1024.0\n  new: 1\nmessages:"));
$is('yaml new group', true, str_contains($yaml->with(['nowhere.deep.new' => $to('1', 'number')])->bytes(), "nowhere:\n  deep:\n    new: 1"));
$is('yaml below a value', 'place', $why(fn () => $yaml->with(['config-version.new' => $to('1', 'number')])));
$is('yaml said', 'main', $open("# main\na: 1", 'yaml')->sheet->get('a')->said);
foreach (["a:\n\tb: 1", 'a', "a: 1\n   b: 2", "a: 'x", "a: b: c", "a: 1\n---\nb: 2", '- a'] as $bad) {
    $is('yaml refuses or closes '.json_encode($bad), true, in_array($why(fn () => $open($bad, 'yaml')), ['broken'], true) || array_any($open($bad, 'yaml')->sheet->entries, fn ($entry) => $entry->closed !== null));
}
$toml = $open($file('velocity.toml'), 'toml');
$is('toml list', true, str_contains($toml->with(['servers.try' => $to(['a'], 'list')])->bytes(), "try = [\n    \"a\"\n]"));
$is('toml point', true, str_contains($toml->with(['advanced.ratio' => $to('2', 'number')])->bytes(), 'ratio = 2.0'));
$is('toml place', true, str_contains($toml->with(['servers.my own' => $to('x')])->bytes(), "]\n\"my own\" = \"x\"\n\n[forced"));
$is('toml top', true, str_contains($toml->with(['new' => $to('true', 'bool')])->bytes(), "\"MODERN\"\nnew = true\n\n[servers]"));
foreach (['a = ', 'a = "x', 'a = [1', 'a = "x" y', '= 1', 'a'] as $bad) {
    $is("toml refuses $bad", 'broken', $why(fn () => $open($bad, 'toml')));
}
$cfg = $open($file('rust.cfg'), 'cfg');
$is('cfg several', 'shape', $cfg->sheet->get('pve')->closed);
$is('cfg comment', true, str_contains($cfg->with(['server.url' => $to('')])->bytes(), 'server.url "" // the page'));
$is('cfg quotes', 'quotes', $why(fn () => $cfg->with(['server.hostname' => $to('a"; quit; "')])));
$is('cfg semicolon', true, str_contains($cfg->with(['server.maxplayers' => $to('5; quit')])->bytes(), 'server.maxplayers "5; quit"'));
$is('cfg way', true, str_ends_with($open($file('fivem.cfg'), 'cfg', ['ways' => ['locale' => 'sets']])->with(['locale' => $to('de-DE')])->bytes(), "changeme\nsets locale \"de-DE\"\n"));
$is('too large', 'large', $why(fn () => $open(str_repeat('a', 1_000_001), 'ini')));
$is('no text', 'encoding', $why(fn () => $open("a\0b", 'ini')));
$is('lines', [['line' => 2, 'before' => ['b'], 'after' => ['x', 'y']], ['line' => 5, 'before' => ['d'], 'after' => []]], Lines::between("a\nb\nc\nd\ne", "a\nx\ny\nc\ne"));

// ---------- by chance: made-up files in every format come back byte for byte, also after a change there and back ----------
$seed = (int) ($argv[1] ?? random_int(1, 1_000_000));
mt_srand($seed);
$pick = fn (array $from) => $from[mt_rand(0, count($from) - 1)];
$word = fn (int $most = 8): string => implode('', array_map(fn () => $pick(str_split('abcdefghijklmnopqrstuvwxyzABCXYZ')), range(1, mt_rand(1, $most))));
$text = fn (): string => implode($pick([' ', '-', '_', '.', ', ', '§', 'ü']), array_map(fn () => $word(), range(1, mt_rand(1, 4))));
$one = [
    'properties' => fn ($k) => [$pick(['', '  ']).$k.$pick(['=', ' = ', ': ', ' ']).$pick(['x', '5', 'true', 'a\:b', '\u00A7a', "a\\\n  b", '']).$pick(['', ' '])],
    'ini' => fn ($k) => [$pick(['', ' ']).$k.$pick(['=', ' = ']).$pick([$text(), '"'.$word().'"', '1.000000', 'True', '']).$pick(['', "\t"])],
    'cfg' => fn ($k) => [$pick(['', 'set ', 'sets ']).$k.' '.$pick(['"'.$text().'"', '5', $word().' '.$word()]).$pick(['', ' // '.$word()])],
    'toml' => fn ($k) => [$pick([$k, "\"$k.x\""]).$pick([' = ', '=']).$pick(['"'.$text().'"', "'".$word()."'", '5', 'true', '[ "a", "b" ]', "[\n  'a', # one\n  \"b\"\n]", "[\n  'a',\n  \"b\",\n]", '{ a = 1 }', "\"\"\"\nx = 1\n\"\"\""]).$pick(['', ' # '.$word()])],
];
$count = 0;
for ($round = 0; $round < 3000; $round++) {
    $format = $pick(['properties', 'ini', 'cfg', 'toml', 'yaml', 'json']);
    $eol = $pick(["\n", "\r\n"]);
    $lines = [];
    $deep = function (int $level) use (&$deep, $pick, $word, $text, $format): array {
        $all = [];
        for ($n = mt_rand(1, 5); $n > 0; $n--) {
            $all['k'.$n.$word(4)] = $level < 3 && mt_rand(0, 3) === 0 ? $deep($level + 1) : $pick([$text(), '', '5', 'true', 'null', ['a', 'b '.$word()], []]);
        }

        return $all;
    };
    if ($format === 'json') {
        $body = json_encode($deep(0), $pick([0, JSON_PRETTY_PRINT, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT]));
        $body = str_replace("\n", $eol, preg_replace('/"(5|true|null)"/', '$1', $body)).$pick(['', $eol]);
    } elseif ($format === 'yaml') {
        $write = function (array $all, string $in) use (&$write, $pick, $word): array {
            $lines = [];
            foreach ($all as $key => $value) {
                if (mt_rand(0, 6) === 0) {
                    $lines[] = $pick(['', $in.'# '.$word(), '# '.$word()]);
                }
                if (is_array($value) && array_is_list($value)) {
                    $lines = [...$lines, "$in$key:".($value === [] ? ' []' : ''), ...array_map(fn ($one) => $in.$pick(['- ', '-  ']).$one, $value)];
                } elseif (is_array($value)) {
                    $lines = [...$lines, "$in$key:", ...$write($value, $in.$pick(['  ', '    ']))];
                } else {
                    $lines[] = "$in$key:".($value === '' ? '' : ' '.$pick([$value, "'$value'", "\"$value\"", "$value # why"]));
                }
            }

            return $lines;
        };
        $body = implode($eol, $write($deep(0), '')).$pick(['', $eol, $eol.$eol]);
    } else {
        for ($n = 0; $n < mt_rand(1, 14); $n++) {
            $lines = [...$lines, ...match (mt_rand(0, 7)) {
                0 => [''], 1 => ['# '.$text()], 2 => $format === 'ini' || $format === 'toml' ? ["[g$n]"] : [''], default => $one[$format]('k'.$n)
            }];
        }
        $body = str_replace("\n", $eol, implode("\n", $lines)).$pick(['', $eol]);
    }
    try {
        $document = $open($body, $format);
    } catch (Refused $problem) {
        $is("$seed/$round $format is read ".json_encode($body), 'read', $problem->why);

        continue;
    }
    $is("$seed/$round $format comes back", $body, $document->with([])->bytes());
    $free = array_filter($document->sheet->entries, fn ($entry) => $entry->closed === null);
    if ($free === []) {
        continue;
    }
    $id = (string) array_rand($free);
    $entry = $free[$id];
    $new = $entry->type === 'list' ? $to(['q', 'r s'], 'list') : ($entry->type === 'number' ? $to('77', 'number') : ($entry->type === 'bool' ? $to('false', 'bool') : $to($pick(['new', 'a b', 'ü', 'x: y', '9']))));
    $result = $why(function () use ($document, $id, $new, $entry, $to, $body, $is, $seed, $round, $format, $values, &$count) {
        $there = $document->with([$id => $new]);
        $is("$seed/$round $format says it", $new['value'], $there->sheet->entries[$id]->value);
        $is("$seed/$round $format at one place ".json_encode([$body, $there->bytes()]), true, count(Lines::between($body, $there->bytes())) <= 1);
        $back = $there->with([$id => $to($entry->value, $entry->type === 'null' ? 'text' : $entry->type)]);
        $is("$seed/$round $format there and back", $values($document), $values($back));
        $is("$seed/$round $format around it", substr($body, 0, $entry->start), substr($back->bytes(), 0, $entry->start));
        $is("$seed/$round $format behind it", true, str_ends_with($back->bytes(), substr($body, $entry->start + $entry->length)));
        $count++;
    });
    $is("$seed/$round $format can be written $id ".json_encode([$new, $body]), 'done', $result);
}
echo "$count made-up files changed and changed back (seed $seed)\n";
if (is_file(__DIR__.'/games.php')) {
    require __DIR__.'/games.php';
}
echo $wrong === 0 ? "$asked right\n" : "$wrong of $asked WRONG\n";
exit($wrong === 0 ? 0 : 1);
