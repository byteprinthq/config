<?php

declare(strict_types=1);

namespace Config;

use Pterodactyl\Events\Extensions\ExtensionRemoving;
use Illuminate\Support\Facades\Event;
use Illuminate\Translation\FileLoader;
use Pterodactyl\Extensions\ExtensionProvider;
use Pterodactyl\Services\Extensions\ExtensionSettingDefinition as Setting;
use Pterodactyl\Services\Extensions\ExtensionSettingsDefinition;

final class ConfigProvider extends ExtensionProvider
{
    public function register(): void
    {
        $this->app->scoped(Catalogue::class);
    }

    public function boot(): void
    {
        $this->loadExtensionTranslations();
        // The sentences for the activity log of the panel, which only reads its own files.
        $loader = $this->app->make('translator')->getLoader();
        if ($loader instanceof FileLoader) {
            $loader->addPath($this->extensionPath('resources', 'activity'));
        }
        $this->registerPermissions('Permissions for the settings files of a server, shown as forms.', [
            'view' => 'Allows a user to see the settings files as forms. They also need the permission to read files.',
            'change' => 'Allows a user to change settings and to go back to an earlier version. They also need the permission to update files.',
        ]);
        $this->registerSettings(new ExtensionSettingsDefinition($this->settings(), [
            Setting::make('keep', 'keep', 20, ['integer', 'between:1,200'])->field('number')
                ->label('Saved versions')->help('How many earlier versions of each file are kept. The oldest goes when a new one comes.'),
        ]));
        // Only for our own addresses: routes nobody asks for make every page of the panel slower.
        if (OwnRoutes::needed($this->id())) {
            $this->registerApiRoutes();
        }
        // The panel takes away the files and the settings. Tables are ours to take, while the migrations are still here.
        Event::listen(ExtensionRemoving::class, function (ExtensionRemoving $event): void {
            if ($event->manifest->id !== $this->id()) {
                return;
            }
            rescue(fn () => $this->app->make('migrator')->reset([$this->extensionPath('database', 'migrations')]));
        });
        $this->registerCommands([ForgetCommand::class]);
    }
}
