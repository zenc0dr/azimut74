<?php namespace Zen\Worker\Classes;

use DB;
use Exception;
use Illuminate\Console\Command;
use Mcmraak\Rivercrs\Classes\CacheSettings;
use Mcmraak\Rivercrs\Models\Checkins as Checkin;
use Zen\Worker\Pools\RiverCrs;

class CollectorCheckinWriter
{
    /** @var Command */
    protected $command;

    /** @var RiverCrs */
    protected $riverCrs;

    /** @var array<string,string> */
    protected $edsBySource = [
        'vodohod' => 'waterway',
        'waterway' => 'waterway',
        'infoflot' => 'infoflot',
        'germes' => 'germes',
        'gama' => 'gama',
        'volga' => 'volga',
    ];

    public function __construct(Command $command)
    {
        $this->command = $command;
        $this->riverCrs = new RiverCrs();
    }

    /**
     * @param array<string,mixed> $document
     */
    /**
     * @param array<string,mixed> $document
     * @return array{ok:bool,source:string,external_id:string,reason:string}
     */
    public function write(array $document): array
    {
        $source = (string) ($document['source_code'] ?? '');
        $edsCode = $this->edsBySource[$source] ?? '';
        $externalId = (int) ($document['external_id'] ?? 0);
        $ship = is_array($document['ship'] ?? null) ? $document['ship'] : [];
        $shipName = trim((string) ($ship['name'] ?? ''));
        $shipExternalId = (int) ($ship['external_id'] ?? 0);
        $dateStart = $this->normalizeDate((string) ($document['date_start'] ?? ''));
        $dateEnd = $this->normalizeDate((string) ($document['date_end'] ?? ''));
        if ($edsCode === '' || $externalId <= 0 || $shipName === '' || $shipExternalId <= 0 || $dateStart === '' || $dateEnd === '') {
            return $this->reject($source, $source, $externalId, 'нет теплохода или дат');
        }
        if (strtotime($dateEnd) < strtotime($dateStart)) {
            return $this->reject($source, $edsCode, $externalId, 'дата конца раньше начала');
        }

        $edsField = $edsCode . '_id';
        if (CacheSettings::shipIsBad($shipName, $edsField)) {
            return $this->reject($source, $edsCode, $externalId, 'теплоход исключён');
        }

        $motorship = $this->riverCrs->getMotorship($shipName, $edsField, $shipExternalId);
        if (!$motorship) {
            return $this->reject($source, $edsCode, $externalId, 'теплоход не сопоставился');
        }

        $waybill = $this->waybill($document, $edsCode);
        if (count($waybill) < 2) {
            return $this->reject($source, $edsCode, $externalId, 'маршрут короче двух точек');
        }

        $prices = $this->prices($document);
        if ($prices === []) {
            return $this->reject($source, $edsCode, $externalId, 'нет цен');
        }

        $checkin = Checkin::where('eds_code', $edsCode)->where('eds_id', $externalId)->first();
        if (!$checkin) {
            $checkin = new Checkin;
            $checkin->eds_code = $edsCode;
            $checkin->eds_id = $externalId;
        }
        $checkin->date = $dateStart;
        $checkin->dateb = $dateEnd;
        $checkin->desc_1 = (string) ($document['description'] ?? '');
        $checkin->motorship_id = $motorship->id;
        $checkin->active = 1;
        $checkin->waybill_id = $waybill;
        $checkin->createCache = false;
        $checkin->save();

        $this->riverCrs->fixCheckin($checkin->id);
        $saved = $this->savePrices($checkin->id, (int) $motorship->id, $edsCode, $prices);
        if (!$saved) {
            $checkin->active = 0;
            $checkin->createCache = false;
            $checkin->save();
            $this->command->line("  {$edsCode}:{$externalId} без цен, заезд {$checkin->id} скрыт");
            return $this->reject($source, $edsCode, $externalId, 'нет цен');
        }

        $cabox = new \Zen\Cabox\Classes\Cabox('rivercrs');
        $cabox->del('rcrs:' . $checkin->id);
        $cabox->del('exist_array:' . $checkin->id);
        $cabox->del('exist:' . $checkin->id);
        Checkin::getResult($checkin->id, true);
        $this->command->line("  запись {$edsCode}:{$externalId} checkin_id={$checkin->id}");
        return ['ok' => true, 'source' => $source, 'external_id' => (string) $externalId, 'reason' => ''];
    }

    /**
     * @param array<int,string> $externalIds
     */
    public function removeListed(string $source, array $externalIds): int
    {
        $edsCode = $this->edsBySource[$source] ?? '';
        if ($edsCode === '' || $externalIds === []) {
            return 0;
        }
        $wanted = [];
        foreach ($externalIds as $externalId) {
            $id = (int) $externalId;
            if ($id > 0) {
                $wanted[$id] = true;
            }
        }
        $deleted = 0;
        foreach (array_chunk(array_keys($wanted), 400) as $chunk) {
            $rows = Checkin::where('eds_code', $edsCode)->whereIn('eds_id', $chunk)->get(['eds_id']);
            foreach ($rows as $row) {
                if ($this->remove($source, (string) $row->eds_id)) {
                    $deleted++;
                }
            }
        }
        return $deleted;
    }

    /**
     * @return array{ok:bool,source:string,external_id:string,reason:string}
     */
    protected function reject(string $source, string $label, int $externalId, string $reason): array
    {
        $this->command->line("  пропуск {$label}:{$externalId}: {$reason}");
        return ['ok' => false, 'source' => $source, 'external_id' => (string) $externalId, 'reason' => $reason];
    }

    public function remove(string $source, string $externalId): bool
    {
        $edsCode = $this->edsBySource[$source] ?? '';
        $id = (int) $externalId;
        if ($edsCode === '' || $id <= 0) {
            return false;
        }
        $checkin = Checkin::where('eds_code', $edsCode)->where('eds_id', $id)->first();
        if (!$checkin) {
            $this->command->line("  снятие {$edsCode}:{$id}: заезда нет");
            return false;
        }
        $actualizer = new CheckinActualizer($this->command, false);
        $actualizer->deleteCheckin((int) $checkin->id);
        $this->command->line("  снятие {$edsCode}:{$id} checkin_id={$checkin->id}");
        return true;
    }

    /**
     * @param array<string,mixed> $document
     * @return array<int,array{town:int,excursion:string,bold:int}>
     */
    protected function waybill(array $document, string $edsCode): array
    {
        $points = is_array($document['waybill'] ?? null) ? $document['waybill'] : [];
        $result = [];
        $last = count($points) - 1;
        foreach ($points as $index => $point) {
            if (!is_array($point)) {
                continue;
            }
            $name = trim(strip_tags((string) ($point['town_name'] ?? '')));
            $name = preg_replace('/\s+/u', ' ', $name);
            if ($name === '') {
                continue;
            }
            $townId = (int) $this->riverCrs->getTownId($name, $edsCode);
            if ($townId <= 0) {
                continue;
            }
            $result[] = [
                'town' => $townId,
                'excursion' => (string) ($point['note'] ?? ''),
                'bold' => ($index === 0 || $index === $last) ? 1 : 0,
            ];
        }
        return $result;
    }

    /**
     * @param array<string,mixed> $document
     * @return array<int,array<string,mixed>>
     */
    protected function prices(array $document): array
    {
        $rows = [];
        foreach (is_array($document['prices'] ?? null) ? $document['prices'] : [] as $price) {
            if (!is_array($price)) {
                continue;
            }
            $value = (int) ($price['price_value'] ?? 0);
            $name = trim((string) ($price['grade_name'] ?? ''));
            if ($value <= 0 || $name === '') {
                continue;
            }
            $rows[] = $price;
        }
        return $rows;
    }

    /**
     * @param array<int,array<string,mixed>> $prices
     */
    protected function savePrices(int $checkinId, int $shipId, string $edsCode, array $prices): bool
    {
        DB::table('mcmraak_rivercrs_nprices')->where('checkin_id', $checkinId)->delete();
        $pricing = [];
        $seen = [];
        foreach ($prices as $price) {
            $name = trim((string) ($price['grade_name'] ?? ''));
            $uid = trim((string) ($price['grade_uid'] ?? ''));
            $sourceId = ctype_digit($uid) ? (int) $uid : null;
            $places = (int) ($price['places_main_qnt'] ?? 1);
            $placesArg = $places > 1 ? $places : null;
            try {
                $cabinId = $this->riverCrs->getCabinCategoryId($name, $shipId, $edsCode, $placesArg, $sourceId);
            } catch (Exception $error) {
                $this->command->line('  категория пропущена: ' . $error->getMessage());
                continue;
            }
            if ($cabinId <= 0) {
                continue;
            }
            $value = (int) ($price['price_value'] ?? 0);
            $placesQnt = max(1, (int) ($price['places_value'] ?? 1));
            $deckName = trim((string) ($price['deck_name'] ?? ''));
            if ($deckName !== '') {
                $deck = $this->riverCrs->getDeck($deckName);
                if ($deck) {
                    $this->riverCrs->deckPivotCheck($cabinId, $deck->id);
                    pricePatch()->setPrice($checkinId, (int) $deck->id, $cabinId, $placesQnt, $value);
                }
            }
            $key = $checkinId . ':' . $cabinId;
            if (isset($seen[$key])) {
                if ($value > $pricing[$seen[$key]]['price_a']) {
                    $pricing[$seen[$key]]['price_a'] = $value;
                }
                continue;
            }
            $seen[$key] = count($pricing);
            $pricing[] = [
                'checkin_id' => $checkinId,
                'cabin_id' => $cabinId,
                'price_a' => $value,
                'price_b' => null,
            ];
        }
        if ($pricing === []) {
            return false;
        }
        DB::table('mcmraak_rivercrs_pricing')->where('checkin_id', $checkinId)->delete();
        DB::table('mcmraak_rivercrs_pricing')->insert($pricing);
        return true;
    }

    protected function normalizeDate(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        $stamp = strtotime($value);
        if (!$stamp) {
            return '';
        }
        return date('Y-m-d H:i:s', $stamp);
    }
}
