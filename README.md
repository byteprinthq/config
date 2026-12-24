# Config

The settings files of a game server as clear forms instead of text files.

Made by [Zrzur](https://zrzur.com), part of [Byteprint](https://github.com/byteprinthq): extensions and a new look for Pterodactyl v2.

![The Config page of a Minecraft server: the settings files and the form](art/page.webp)

## What you get

- A page on every server that finds the settings files that are there and shows them as a form: groups, plain names, short explanations, the usual value.
- A search over all settings of all files of the server.
- "Default" beside every setting that differs from the game's own default, and "Undo" for a change that is not saved yet.
- Before saving you see every change, and the lines in the file when you want them.
- The file as it was before each save is kept. One press shows what going back would change, one more goes back.
- A note when the server has to restart before a change counts, with the button for it.
- Presets such as "Peaceful with friends", "Hard survival" or "Optimized for a small machine". Each shows what it would change and then fills the form. You save.
- For Minecraft: the text of the server list with colours and a preview, and the server icon made from any picture.
- The text editor is one press away. When somebody changed the file meanwhile, nothing is overwritten and what you typed stays.
- The owner can lock settings such as the port or the number of players, with a reason people can read.
- Other games are added with a small JSON file. No code.

## Every feature in pictures

### Change a setting without the file

A changed value is marked, "Undo" takes it back, and "Default" sets the game's own value. A bar counts what is not saved yet.

![Two changed settings and the bar with "Review and save"](art/changed.webp)

### Find a setting

The search looks through all settings of all files.

![A search for "distance" with results from more than one file](art/search.webp)

### See what will change before you save

The list shows before and after, and the lines of the file when you want them.

![The question before saving, with the changed lines](art/review.webp)

A running server takes many settings only after a restart. The page says so and has the button.

![The note that the changes wait for a restart](art/restart.webp)

### Go back to an earlier version

Each save keeps the file as it was.

![The list of earlier versions](art/versions.webp)

![What restoring a version would change](art/restore.webp)

### Fill the form with a preset

![The list of presets](art/presets.webp)

### The message and the icon of the server list

Colours and styles are buttons, and the preview shows the result.

![The message with colour buttons and a preview](art/motd.webp)

Any picture becomes the 64 by 64 icon.

![The server icon](art/icon.webp)

### Lock a setting for everybody

The owner of the panel picks a setting and says why, under Admin, Config.

![Locking a setting with a reason](art/lock.webp)

![The admin page with locked settings and games](art/owner.webp)

### Choose how many versions are kept

![The Config settings in the admin area](art/admin.webp)

### In Arabic and on a phone

<img src="art/arabic.webp" width="66%" alt="The Config page in Arabic, from right to left"> <img src="art/phone.webp" width="26%" alt="The Config page on a phone">

Seven languages: English, Arabic, German, French, Spanish, Russian, Chinese. The panel takes the entry in the menu ("Config") from the package, so that one word stays English.

## Games

| Game | Files |
|---|---|
| Minecraft Java | `server.properties`, `bukkit.yml`, `spigot.yml`, `config/paper-global.yml`, `config/paper-world-defaults.yml`, `velocity.toml` |
| Minecraft Bedrock | `server.properties` |
| Palworld | `PalWorldSettings.ini` |
| ARK: Survival Evolved | `GameUserSettings.ini`, `Game.ini` |
| Valheim | startup options (it has no settings file) |
| Rust | `server/*/cfg/server.cfg` |
| Counter-Strike 2, Garry's Mod | `cfg/server.cfg` |
| Terraria | `serverconfig.txt` |
| Satisfactory | `Game.ini`, `Engine.ini` |
| Factorio | `server-settings.json` |
| Project Zomboid | `Zomboid/Server/*.ini` |
| FiveM and RedM | `server.cfg` |

The forms hold the most used settings, for `server.properties` of Minecraft Java all of them. Everything else in a file is shown too, under the name the
game uses, without an explanation. We explain only what we found in a source, and each page names its sources.

## Files stay as they are

Only the values you change are written. Comments, order, blanks, unknown settings, line endings and the way the letters are stored stay as they were. Before a
file is written it is read again: if anything else than your change moved, nothing is saved and the page says so. A setting that is in a file twice, or that is
written in a way we cannot change safely, is shown and only the text editor changes it. Files over 1 MB are not opened.

## Install

    byp install https://github.com/byteprinthq/config

You need Pterodactyl v2 and [byp](https://github.com/byteprinthq/byteprint). Without byp: take the `.byp` file from the newest release, rename it to
`.pteroext` and upload it under Admin, Extensions.

## With Plans

With the extension [Plans](https://github.com/byteprinthq/plans) the owner of the panel decides per game and egg where this page is open. There are no further limits: which settings stay locked is set under Admin, Config, as before.

## Settings

Admin, Extensions, Config: how many earlier versions of each file are kept (20 at first).

Admin, Config: the locks and the descriptions of other games.

A lock holds in the form, for everybody but administrators. It does not hold in the panel's text editor or over SFTP. A value the panel itself writes at every
start, such as the port in many eggs, is always locked.

## Rights

The owner of a server and administrators may do everything. For subusers:

| Right | Allows | Needs as well |
|---|---|---|
| `ext.config.view` | see the settings and earlier versions | read files and their contents |
| `ext.config.change` | save, go back, change the icon | update files; create files for a new file or icon, delete files to remove the icon |

Startup options need the panel's rights for the startup page instead. Changes are written into the server's activity log with the names of the settings, never
with their values. Earlier versions are stored encrypted in the panel's database, because settings files hold passwords.

The form is told only whether a password or token is set, not what it is. "Show" asks for that one value, needs the same rights as the form, and is
written into the activity log, again without the value.

## What leaves your panel

Nothing. The panel talks to your own nodes, as it does for the file manager.

## Add another game

Under Admin, Config you download any description, change it and add it again. It is checked first, and mistakes are named with their place. A description with
the id of one of ours takes its place until you remove it. It is data only: nothing in it is ever run.

```json
{
  "id": "my-game",
  "game": "My game",
  "name": { "en": "Server settings", "de": "Servereinstellungen" },
  "paths": ["config/server.ini"],
  "format": "ini",
  "groups": [
    {
      "name": "Players",
      "fields": {
        "[Server]MaxPlayers": { "name": "Places", "kind": "int", "default": "16", "min": 1, "max": 64 },
        "[Server]Password": { "name": "Join password", "kind": "secret" },
        "[Server]Mode": { "name": "Way of playing", "kind": "choice", "default": "0", "choices": { "0": "Together", "1": "Against each other" } }
      }
    }
  ],
  "sets": [
    { "name": "Small group", "about": "Eight places, everybody together.", "values": { "[Server]MaxPlayers": "8", "[Server]Mode": "0" } }
  ]
}
```

A text is either one text or an object with `en` and any of `ar`, `de`, `fr`, `es`, `ru`, `zh-Hans`.

| Word | What it is |
|---|---|
| `id` | small letters, digits and hyphens |
| `game`, `name`, `about` | the game, the file in a few words, a sentence above the form |
| `paths` | where the file is, seen from the server's folder. `*` stands for one name |
| `marks` | settings of which one has to be in the file. For two games with a file of the same name |
| `format` | `properties`, `ini`, `cfg`, `json`, `yaml`, `toml`, or `startup` for startup options |
| `eggs` | for `startup`: a part of the egg's name |
| `comments` | whether a comment `above` or `below` a setting is shown as its explanation, or `none` |
| `caseless` | capital and small letters are the same |
| `tuple` | for `ini`: the setting that holds many others in one line, such as Palworld's `OptionSettings` |
| `ways` | for `cfg`: words in front of a setting, such as `set` and `setr` |
| `template` | the game's example file, from which a missing file begins |
| `begin` | the page may make the file when only its folder is there |
| `stopped` | the game writes the file itself, so the server has to be stopped before saving |
| `icon` | the server has a `server-icon.png` |
| `sources` | https addresses where the explanations come from |

| Word of a field | What it is |
|---|---|
| `kind` | `switch`, `int`, `number`, `text`, `secret`, `choice`, `list`, `motd` |
| `name`, `help` | plain name and explanation. Leave them out when you are not sure |
| `default` | the usual value, written as in the file |
| `min`, `max`, `unit` | for numbers. Units: `seconds`, `minutes`, `hours`, `days`, `ticks`, `ms`, `blocks`, `chunks` |
| `words` | words that work in place of the number, such as `default` |
| `choices` | possible values with their names |
| `on`, `off` | how a switch is written when it is not `true` and `false` |
| `pattern`, `long`, `filled` | for texts: a regular expression, the most signs, must not be empty |
| `since`, `until` | the version of the game that brought it or no longer has it |

A key is the way to the value: `max-players`, `[Section]Key` for `ini`, `chunks.delay-chunk-unloads-by` for `yaml`, `json` and `toml`. The files in `games/` are good examples.

## Good to know

- Project Zomboid's `SandboxVars.lua` is a program, not a settings file. It is not shown.
- A game may read a file only when it starts, or write it when it stops. For the games that write their file, saving waits until the server is stopped.

## Remove it

    docker compose exec panel php artisan config:forget
    byp remove config

The earlier versions and your own descriptions go with the extension (`byp remove config` alone takes them too). The files of your servers stay as they are.

## Build it yourself

    byp dev

## Made by Zrzur

This is part of [Byteprint](https://github.com/byteprinthq), a volunteer project by [Zrzur](https://zrzur.com), the open-source group chat for friends and communities.
Questions and wishes: the issues here, or the [Zrzur server](https://zrzur.cc/zrzur).

## Licence

[PolyForm Perimeter 1.0.0](LICENSE). Copyright (c) 2026 [Zrzur](https://zrzur.com). In plain words (the licence itself is what counts):

- You may use it for free, also on a panel you earn money with.
- You may read the code, change it for yourself, and send changes back.
- You may not sell it, sell a changed version, or offer something in its place, not even for free.
- The notice with our name stays in every copy.
- Parts that came from others keep their own licence. They are named in the file.

The source is open to read; it is not "open source" in the sense of the Open Source Initiative, because of the third point.
