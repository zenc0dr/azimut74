<?php namespace Zen\Worker\Console;

use Illuminate\Console\Command;
use Symfony\Component\Console\Input\InputOption;
use Mcmraak\Rivercrs\Models\Checkins as Checkin;
use Zen\Cabox\Classes\Cabox;
use Zen\Worker\Classes\CollectorCheckinWriter;

class CollectorSync extends Command
{
    protected $name = 'worker:collector-sync';
    protected $description = 'Забрать ленту vortex-collector и обновить заезды RiverCrs';

    public function handle()
    {
        $lockPath = storage_path('collector-sync.lock');
        $lock = fopen($lockPath, 'c');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
            $this->info('worker:collector-sync уже выполняется');
            return 0;
        }

        $base = rtrim((string) env('COLLECTOR_URL', ''), '/');
        if ($base === '') {
            $this->error('COLLECTOR_URL пуст');
            return 1;
        }

        $cursorPath = storage_path('collector-sync.json');
        $sinceOption = $this->option('since');
        if (is_string($sinceOption) && $sinceOption !== '') {
            $cursor = $sinceOption;
        } else {
            $cursor = $this->readCursor($cursorPath);
        }

        $writer = new CollectorCheckinWriter($this);
        $changed = 0;
        $batches = 0;
        $accepted = [];
        $skipped = [];
        $touched = [];

        while ($batches < 20) {
            $payload = $this->fetch($base, $cursor);
            if ($payload === null) {
                $this->error('лента недоступна');
                return 1;
            }
            $items = is_array($payload['items'] ?? null) ? $payload['items'] : [];
            if ($items === []) {
                break;
            }
            foreach ($items as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $action = (string) ($item['action'] ?? '');
                $sourceCode = (string) ($item['source_code'] ?? '');
                $externalId = (string) ($item['external_id'] ?? '');
                if ($action === 'delete') {
                    $checkinId = $this->checkinId($sourceCode, $externalId);
                    if ($writer->remove($sourceCode, $externalId)) {
                        $changed++;
                        if ($checkinId > 0) {
                            $touched[$checkinId] = true;
                        }
                    }
                    if ($sourceCode !== '' && $externalId !== '') {
                        $accepted[] = ['source_code' => $sourceCode, 'external_id' => $externalId];
                    }
                    continue;
                }
                $document = is_array($item['document'] ?? null) ? $item['document'] : null;
                if (!$document) {
                    continue;
                }
                $result = $writer->write($document);
                if (!empty($result['ok'])) {
                    $changed++;
                    $checkinId = $this->checkinId((string) $result['source'], (string) $result['external_id']);
                    if ($checkinId > 0) {
                        $touched[$checkinId] = true;
                    }
                    $accepted[] = [
                        'source_code' => (string) $result['source'],
                        'external_id' => (string) $result['external_id'],
                    ];
                } elseif (!empty($result['reason'])) {
                    $skipped[] = [
                        'source_code' => (string) $result['source'],
                        'external_id' => (string) $result['external_id'],
                        'reason' => (string) $result['reason'],
                    ];
                }
            }
            $next = (string) ($payload['cursor'] ?? '');
            if ($next === '' || $next === $cursor) {
                // since включительный: последняя запись возвращается снова, а курсор ответа равен её updated_at.
                // Короткая пачка значит, что это хвост, а не усечённая страница одного и того же миллисекундного штампа.
                if (count($items) < 100) {
                    $boundary = $this->latestUpdatedAt($items);
                    $advanced = $this->advanceCursor($boundary !== '' ? $boundary : $cursor);
                    if ($advanced !== $cursor) {
                        $cursor = $advanced;
                        $this->writeCursor($cursorPath, $cursor);
                    }
                }
                break;
            }
            $cursor = $next;
            $this->writeCursor($cursorPath, $cursor);
            $batches++;
        }

        $changed += $this->reconcileRemoved($base, $writer);
        $this->postAck($base, $cursor, $accepted, $skipped);

        if ($changed > 0) {
            $this->invalidateCheckinCaches(array_keys($touched));
        }
        $this->info("worker:collector-sync готово, изменений {$changed}, курсор {$cursor}");
        return 0;
    }

    /**
     * @param array<int,int> $checkinIds
     */
    protected function invalidateCheckinCaches(array $checkinIds): void
    {
        $cabox = new Cabox('rivercrs');
        foreach ($checkinIds as $id) {
            $id = (int) $id;
            if ($id <= 0) {
                continue;
            }
            $cabox->del('rcrs:' . $id);
            $cabox->del('exist_array:' . $id);
            $cabox->del('exist:' . $id);
            \Cache::forget('exist:' . $id);
        }
        \Cache::forget('rivercrs.FilterDATA.ru');
    }

    protected function checkinId(string $source, string $externalId): int
    {
        $edsBySource = [
            'vodohod' => 'waterway',
            'waterway' => 'waterway',
            'infoflot' => 'infoflot',
            'germes' => 'germes',
            'gama' => 'gama',
            'volga' => 'volga',
        ];
        $edsCode = $edsBySource[$source] ?? '';
        $id = (int) $externalId;
        if ($edsCode === '' || $id <= 0) {
            return 0;
        }
        $checkin = Checkin::where('eds_code', $edsCode)->where('eds_id', $id)->first(['id']);
        return $checkin ? (int) $checkin->id : 0;
    }

    protected function readCursor(string $path): string
    {
        if (is_file($path)) {
            $raw = json_decode((string) file_get_contents($path), true);
            if (is_array($raw) && !empty($raw['cursor'])) {
                return (string) $raw['cursor'];
            }
        }
        $cursor = gmdate('Y-m-d\TH:i:s\Z');
        $this->writeCursor($path, $cursor);
        return $cursor;
    }

    protected function writeCursor(string $path, string $cursor): void
    {
        file_put_contents($path, json_encode(['cursor' => $cursor], JSON_UNESCAPED_SLASHES));
    }

    /**
     * @param array<int,mixed> $items
     */
    protected function latestUpdatedAt(array $items): string
    {
        $latest = '';
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $updatedAt = (string) ($item['updated_at'] ?? '');
            if ($updatedAt !== '' && ($latest === '' || strcmp($updatedAt, $latest) > 0)) {
                $latest = $updatedAt;
            }
        }
        return $latest;
    }

    protected function advanceCursor(string $cursor): string
    {
        if (!preg_match('/^(\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2})(?:\.(\d{1,6}))?Z$/', $cursor, $match)) {
            return $cursor;
        }
        $fraction = str_pad(substr($match[2] ?? '', 0, 6), 6, '0');
        $stamp = \DateTimeImmutable::createFromFormat(
            'Y-m-d\TH:i:s.u',
            $match[1] . '.' . $fraction,
            new \DateTimeZone('UTC')
        );
        if (!$stamp) {
            return $cursor;
        }
        return $stamp->modify('+1 millisecond')->format('Y-m-d\TH:i:s.v\Z');
    }

    /**
     * @param array<int,array<string,string>> $accepted
     * @param array<int,array<string,string>> $skipped
     */
    protected function postAck(string $base, string $cursor, array $accepted, array $skipped): void
    {
        $payload = json_encode([
            'cursor' => $cursor,
            'accepted' => $accepted,
            'skipped' => $skipped,
        ], JSON_UNESCAPED_UNICODE);
        if ($payload === false) {
            return;
        }
        $handle = curl_init($base . '/ack');
        curl_setopt_array($handle, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => ['Accept: application/json', 'Content-Type: application/json'],
        ]);
        $body = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
        curl_close($handle);
        if ($body === false || $status < 200 || $status >= 300) {
            $this->line('подтверждение коллектору не принято');
        }
    }

    protected function reconcileRemoved(string $base, CollectorCheckinWriter $writer): int
    {
        $payload = $this->fetchUrl($base . '/catalog/removed');
        if (!is_array($payload)) {
            $this->line('сверка снятых с каталога недоступна');
            return 0;
        }
        $sources = is_array($payload['sources'] ?? null) ? $payload['sources'] : null;
        if ($sources === null) {
            $this->line('сверка снятых с каталога недоступна');
            return 0;
        }
        $deleted = 0;
        foreach ($sources as $source) {
            if (!is_array($source)) {
                continue;
            }
            $live = (int) ($source['live'] ?? 0);
            if ($live <= 0) {
                if ((int) ($source['removed'] ?? 0) > 0) {
                    $this->line('сверка снятых пропущена: ' . (string) ($source['source_code'] ?? ''));
                }
                continue;
            }
            $ids = [];
            foreach (is_array($source['ids'] ?? null) ? $source['ids'] : [] as $id) {
                $ids[] = (string) $id;
            }
            $deleted += $writer->removeListed((string) ($source['source_code'] ?? ''), $ids);
        }
        return $deleted;
    }

    /**
     * @return array<string,mixed>|null
     */
    protected function fetchUrl(string $url): ?array
    {
        $handle = curl_init($url);
        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
        ]);
        $body = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
        curl_close($handle);
        if ($body === false || $status < 200 || $status >= 300) {
            return null;
        }
        $decoded = json_decode($body, true);
        return is_array($decoded) ? $decoded : null;
    }

    protected function fetch(string $base, string $cursor): ?array
    {
        $url = $base . '/changes?since=' . rawurlencode($cursor) . '&limit=100';
        $handle = curl_init($url);
        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
        ]);
        $body = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
        curl_close($handle);
        if ($body === false || $status < 200 || $status >= 300) {
            return null;
        }
        $decoded = json_decode($body, true);
        return is_array($decoded) ? $decoded : null;
    }

    protected function getOptions()
    {
        return [
            ['since', null, InputOption::VALUE_OPTIONAL, 'Курсор ISO, не записывается как стартовый сам по себе', null],
        ];
    }
}
