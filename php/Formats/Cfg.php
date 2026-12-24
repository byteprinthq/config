<?php

declare(strict_types=1);

namespace Config\Formats;

use Config\Refused;

/** The command files of Source, Rust and FiveM: one command a line, a setting is its name and a value. */
final class Cfg extends Format
{
    /** Commands that do something; they are no settings, and there can be many of them. */
    private const string DOES = '/^(exec|ensure|start|stop|restart|refresh|add_ace|add_principal|remove_ace|remove_principal|alias|bind|echo|say|writeid|writeip|banid|addip|endpoint_add_tcp|endpoint_add_udp|load_server_icon|sv_logfile_cmd|log|map|changelevel|oxide\.\w+|setmaster|heartbeat)$/i';

    public function read(string $text): Sheet
    {
        $sheet = $this->sheet();
        $sheet->places[''] = ['at' => strlen($text), 'indent' => ''];
        $said = [];
        foreach (self::lines($text) as $at => $line) {
            if (preg_match('/^\s*(?:#|\/\/)/', $line)) {
                $said[] = $line;

                continue;
            }
            $comment = self::said($said);
            $said = [];
            if (! preg_match('/^(\s*(?:(?:set|sets|setr|seta|setu)[ \t]+)?([A-Za-z_][\w.\-]*)[ \t]+)(.*)$/s', $line, $found) || preg_match(self::DOES, $found[2])) {
                continue;
            }
            $start = $at + strlen($found[1]);
            [$name, $rest] = [$found[2], $found[3]];
            if (preg_match('/^"([^"]*)"[ \t]*(?:(?:#|\/\/).*)?$/s', $rest, $inner)) {
                $sheet->add(new Entry($name, $start, strlen($inner[1]) + 2, $inner[1], 'text', '"', null, $comment));

                continue;
            }
            preg_match('/^(.*?)\s*(?:(?<!\S)#.*|\/\/.*)?$/s', $rest, $inner);
            // Several commands or loose quotes in one line: better not touched.
            $closed = strpbrk($inner[1], ';"') !== false ? 'shape' : null;
            if ($inner[1] !== '') {
                $sheet->add(new Entry($name, $start, strlen($inner[1]), $inner[1], 'text', '', $closed, $comment));
            }
        }

        return $sheet;
    }

    public function write(string|array $value, string $type, ?Entry $entry): string
    {
        $value = self::line(is_array($value) ? implode(',', $value) : $value);
        throw_if(str_contains($value, '"'), Refused::class, 'quotes');
        throw_if(str_ends_with($value, '\\'), Refused::class, 'characters');

        return ($entry->style ?? '') === '' && $type !== 'text' && preg_match('/^[\w.\-]+$/D', $value) ? $value : "\"$value\"";
    }

    public function insert(string $text, Sheet $sheet, string $id, string|array $value, string $type): string
    {
        $way = $this->options['ways'][$id] ?? '';

        return self::put($text, $sheet->places[''], ($way === '' ? '' : "$way ").$id.' '.$this->write($value, $type, null));
    }
}
