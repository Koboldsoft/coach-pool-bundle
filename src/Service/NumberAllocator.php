<?php
namespace Koboldsoft\CoachPoolBundle\Service;

use Contao\System;

/** One durable journal per installation. Keep var/coach-pool when deploying/backing up. */
class NumberAllocator
{
    private HubSpotClient $hubspot;
    private string $directory;

    public function __construct(HubSpotClient $hubspot, string $directory)
    {
        $this->hubspot = $hubspot;
        $this->directory = $directory;
    }

    public static function cron(): void
    {
        $container = System::getContainer();
        try {
            $container->get(self::class)->run();
        } catch (\Throwable $e) {
            $container->get(CoachPool::class)->logLoadFailure($e);
        }
    }

    public function run(): int
    {
        if (!is_dir($this->directory) && !mkdir($this->directory, 0700, true) && !is_dir($this->directory)) {
            throw new \RuntimeException('Nummernprotokoll konnte nicht angelegt werden.');
        }
        $lock = fopen($this->directory.'/numbers.lock', 'c');
        if ($lock === false) { throw new \RuntimeException('Nummernsperre fehlt.'); }
        if (!flock($lock, LOCK_EX | LOCK_NB)) { fclose($lock); return 0; }
        try {
            $path = $this->directory.'/numbers.json';
            $state = is_file($path) ? json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR) : ['maximum' => 0, 'reserved' => []];
            if (!is_array($state) || !isset($state['maximum'], $state['reserved']) || !is_int($state['maximum']) || !is_array($state['reserved'])) {
                throw new \RuntimeException('Ungültiges Nummernprotokoll.');
            }
            $contacts = $this->hubspot->numberedContacts();
            $used = [];
            foreach ($contacts as $id => $p) {
                $number = trim((string) ($p['pool_nummer'] ?? ''));
                if ($number === '') { continue; }
                if (!ctype_digit($number) || (int) $number < 1 || strlen(ltrim($number, '0')) > 9) {
                    throw new \RuntimeException('Ungültige bestehende Anfrage-Nummer. Bitte in HubSpot korrigieren.');
                }
                $n = (int) $number;
                if (isset($used[$n]) && $used[$n] !== (string) $id) {
                    throw new \RuntimeException('Doppelte Anfrage-Nummer. Bitte in HubSpot korrigieren.');
                }
                $used[$n] = (string) $id;
                $state['maximum'] = max($state['maximum'], $n);
            }
            // Reservations survive uncertain PATCH responses and delayed HubSpot reads.
            foreach ($state['reserved'] as $id => $n) {
                if (!is_int($n) || $n < 1) { throw new \RuntimeException('Ungültige Nummernreservierung.'); }
                $state['maximum'] = max($state['maximum'], $n);
                if (isset($used[$n]) && $used[$n] !== (string) $id) {
                    throw new \RuntimeException('Reservierte Anfrage-Nummer wurde manuell anderweitig vergeben.');
                }
            }
            $count = 0;
            foreach ($contacts as $id => $p) {
                if (!empty($p['archived']) || !in_array($p['pool_status'] ?? '', array_merge(HubSpotClient::OPEN, [HubSpotClient::INTERESTED]), true)) { continue; }
                $number = trim((string) ($p['pool_nummer'] ?? ''));
                if ($number !== '') {
                    $n = (int) $number;
                } else {
                    $n = $state['reserved'][$id] ?? ++$state['maximum'];
                    $state['reserved'][$id] = $n;
                }
                $formatted = sprintf('%02d', $n);
                if (($p['pool_nummer'] ?? '') === $formatted) { continue; }
                $encoded = json_encode($state, JSON_THROW_ON_ERROR);
                $temp = $path.'.tmp';
                if (file_put_contents($temp, $encoded) !== strlen($encoded) || !rename($temp, $path)) {
                    throw new \RuntimeException('Nummernreservierung konnte nicht gespeichert werden.');
                }
                // Re-read immediately before writing; preserve intervening manual edits/status changes.
                $current = $this->hubspot->contact((string) $id, ['pool_nummer', 'pool_status']);
                if (!empty($current['archived']) || ($current['properties']['pool_nummer'] ?? '') !== ($p['pool_nummer'] ?? '') || ($current['properties']['pool_status'] ?? '') !== ($p['pool_status'] ?? '')) { continue; }
                $this->hubspot->updateNumber((string) $id, $formatted);
                ++$count;
            }
            return $count;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
