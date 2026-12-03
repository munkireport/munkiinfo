<?php

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(Munkiinfo_model::class, function (Faker\Generator $faker) {
    $pairs = [
        ['key' => 'SoftwareRepoURL', 'value' => 'https://munki.example.invalid/repo'],
        ['key' => 'ClientIdentifier', 'value' => 'demo-mac'],
        ['key' => 'ManagedInstallDir', 'value' => '/Library/Managed Installs'],
        ['key' => 'InstallAppleSoftwareUpdates', 'value' => $faker->randomElement(['True', 'False'])],
        ['key' => 'AppleSoftwareUpdatesOnly', 'value' => 'False'],
        ['key' => 'SoftwareUpdateServerURL', 'value' => ''],
        ['key' => 'DaysBetweenNotifications', 'value' => (string) $faker->randomElement([1, 2, 7])],
        ['key' => 'UseClientCertificate', 'value' => 'False'],
        ['key' => 'IgnoreSystemProxies', 'value' => 'False'],
        ['key' => 'LogFile', 'value' => '/Library/Managed Installs/Logs/ManagedSoftwareUpdate.log'],
        ['key' => 'LocalOnlyManifest', 'value' => ''],
        ['key' => 'FollowHTTPRedirects', 'value' => 'all'],
    ];
    $p = $faker->randomElement($pairs);

    return [
        'munkiinfo_key' => $p['key'],
        'munkiinfo_value' => $p['value'],
    ];
});
