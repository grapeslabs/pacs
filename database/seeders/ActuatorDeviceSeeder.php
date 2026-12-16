<?php

namespace Database\Seeders;

use App\Models\ActuatorDevice;
use GrapesLabs\PinvideoSkud\Models\SkudController;
use Illuminate\Database\Seeder;

class ActuatorDeviceSeeder extends Seeder
{
    public function run(): void
    {
        $controller = SkudController::query()->orderBy('id')->first();

        $devices = [
            [
                'name' => 'Шлагбаум КПП-1 (въезд)',
                'driver_key' => 'dingtian-dt-r002',
                'settings' => [
                    'host' => '192.168.10.51',
                    'port' => 502,
                    'unit_id' => 1,
                    'relay' => 1,
                    'duration' => 5,
                ],
                'status' => ActuatorDevice::STATUS_ACTIVE,
            ],
            [
                'name' => 'Шлагбаум КПП-1 (выезд)',
                'driver_key' => 'dingtian-dt-r002',
                'settings' => [
                    'host' => '192.168.10.52',
                    'port' => 502,
                    'unit_id' => 1,
                    'relay' => 2,
                    'duration' => 5,
                ],
                'status' => ActuatorDevice::STATUS_ACTIVE,
            ],
            [
                'name' => 'Ворота склада',
                'driver_key' => 'modbus-tcp',
                'settings' => [
                    'host' => '192.168.20.30',
                    'port' => 502,
                    'unit_id' => 16,
                    'function' => 'coil',
                    'address' => 0,
                    'on_value' => 1,
                    'off_value' => 0,
                ],
                'status' => ActuatorDevice::STATUS_ACTIVE,
            ],
            [
                'name' => 'Калитка служебного входа',
                'driver_key' => 'modbus-tcp',
                'settings' => [
                    'host' => '192.168.20.31',
                    'port' => 502,
                    'unit_id' => 2,
                    'function' => 'register',
                    'address' => 4,
                    'on_value' => 256,
                    'off_value' => 0,
                ],
                'status' => ActuatorDevice::STATUS_INACTIVE,
            ],
            [
                'name' => 'Реле парковочного барьера',
                'driver_key' => 'http',
                'settings' => [
                    'base_url' => 'http://192.168.30.10',
                    'channel' => '0',
                    'open_url' => '{base_url}/relay/{channel}?turn=on',
                    'close_url' => '{base_url}/relay/{channel}?turn=off',
                    'method' => 'GET',
                ],
                'status' => ActuatorDevice::STATUS_ACTIVE,
            ],
        ];

        if ($controller !== null) {
            $devices[] = [
                'name' => 'Дверь СКУД — центральный вход',
                'driver_key' => 'skud-controller',
                'settings' => [
                    'controller_id' => $controller->id,
                ],
                'status' => ActuatorDevice::STATUS_ACTIVE,
            ];
        }

        foreach ($devices as $device) {
            ActuatorDevice::create($device + [
                'created_at' => now()->subDays(rand(20, 300)),
                'updated_at' => now()->subDays(rand(1, 20)),
            ]);
        }

        $this->command->info('✅ Создано исполнительных устройств: ' . ActuatorDevice::count());
    }
}
