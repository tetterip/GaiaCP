<?php

namespace App\Filament\Forms;

use App\Provisioning\PackageOptions;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;

/**
 * The package / service plan picker: a normal searchable dropdown with the server's packages (with their disk space
 * and bandwidth where the panel gives them),
 * plus the current value, and "create" for a name the server did not return (unreachable server).
 */
class PackageSelect
{
    /**
     * @param  Closure  $serverId  evaluated like any Filament closure (Get $get, $record, …): a server, or a product's servers
     * @param  ?Closure  $reseller  evaluated the same way: true lists what a reseller account is made from (reseller plans)
     */
    public static function make(Closure $serverId, string $name = 'package', ?Closure $reseller = null): Select
    {
        return Select::make($name)
            ->label('Package')
            ->searchable()
            ->options(function (Select $component, ?string $state) use ($serverId, $reseller) {
                // "basic · 5 GB disk · 50 GB bandwidth" where the panel says how big each one is
                $servers = $component->evaluate($serverId);
                $asReseller = $reseller !== null && (bool) $component->evaluate($reseller);
                $packages = is_array($servers) ? PackageOptions::commonLabels($servers, $asReseller) : PackageOptions::labels($servers, $asReseller);

                if (filled($state) && ! isset($packages[$state])) {
                    $packages[$state] = $state;
                }

                return $packages;
            })
            ->createOptionForm([
                TextInput::make('name')
                    ->label('Package name')
                    ->required()
                    ->maxLength(255),
            ])
            ->createOptionUsing(fn (array $data): string => trim($data['name']))
            ->createOptionModalHeading(__('Package not listed by the server'));
    }

    /**
     * The reseller's privileges where the panel names them apart from the package (WHM's ACL lists): shown for a reseller
     * account on a server that lists some, or once it has a value.
     *
     * @param  Closure  $serverId  as make(): a server, or a product's servers (the first one's lists)
     * @param  Closure  $reseller  whether it is a reseller account
     */
    public static function resellerAcl(Closure $serverId, Closure $reseller): Select
    {
        $lists = function (Select $component, ?string $state) use ($serverId): array {
            $servers = $component->evaluate($serverId);
            $names = PackageOptions::resellerPrivileges(is_array($servers) ? (array_values(array_filter($servers))[0] ?? null) : $servers);
            $options = array_combine($names, $names);

            if (filled($state) && ! isset($options[$state])) {
                $options[$state] = $state;
            }

            return $options;
        };

        return Select::make('reseller_acl')
            ->label('Reseller privileges')
            ->searchable()
            ->options($lists)
            ->placeholder(__('None'))
            ->visible(fn (Select $component, ?string $state) => (bool) $component->evaluate($reseller) && $lists($component, $state) !== [])
            ->helperText(__('The privilege list (ACL) the reseller gets in WHM; set them up under WHM → Edit Reseller Nameservers and Privileges.'))
            ->createOptionForm([
                TextInput::make('name')
                    ->label('Privilege list name')
                    ->required()
                    ->maxLength(255),
            ])
            ->createOptionUsing(fn (array $data): string => trim($data['name']))
            ->createOptionModalHeading(__('Privilege list not listed by the server'));
    }
}
