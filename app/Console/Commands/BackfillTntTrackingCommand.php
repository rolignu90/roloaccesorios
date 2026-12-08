<?php

namespace App\Console\Commands;

use App\Models\LogisticsShipment;
use App\Models\Sale;
use App\Models\ShippingCarrier;
use App\Services\SistrackClient;
use Illuminate\Console\Command;
use Throwable;

class BackfillTntTrackingCommand extends Command
{
    protected $signature = 'tnt:backfill-tracking {--all : Volver a consultar aunque ya tengan tracking}';

    protected $description = 'Guarda el código de tracking y el enlace público de T&T en ventas y envíos ya creados';

    public function handle(SistrackClient $client): int
    {
        $carriers = ShippingCarrier::query()->where('sistrack_enabled', true)->get()->filter->usesTnt();
        if ($carriers->isEmpty()) {
            $this->warn('No hay empresa de envío conectada a T&T.');

            return self::SUCCESS;
        }

        foreach ($carriers as $carrier) {
            $client->useCarrier($carrier)->login();

            foreach ([Sale::class => 'ventas', LogisticsShipment::class => 'envíos'] as $model => $label) {
                $rows = $model::query()
                    ->where('shipping_carrier_id', $carrier->id)
                    ->where('courier_provider', SistrackClient::PROVIDER_TNT)
                    ->whereNotNull('sistrack_external_id')
                    ->when(! $this->option('all'), fn ($q) => $q->whereNull('courier_tracking_code'))
                    ->get(['id', 'number', 'sistrack_external_id']);

                $ok = 0;
                foreach ($rows as $row) {
                    try {
                        $fields = $client->getOrder($row->sistrack_external_id)['fields'];
                        $model::query()->whereKey($row->id)->update(array_filter([
                            'courier_tracking_code' => isset($fields['tracking_code']) ? (string) $fields['tracking_code'] : null,
                            'courier_tracking_url' => $fields['tracking_url'] ?? null,
                        ]));
                        $ok++;
                    } catch (Throwable $e) {
                        $this->error($row->number.': '.$e->getMessage());
                    }
                }

                $this->info($carrier->name.' · '.$label.': '.$ok.' de '.$rows->count().' actualizados.');
            }
        }

        return self::SUCCESS;
    }
}
