<?php
declare(strict_types=1);
require __DIR__.'/run.php';

use Koboldsoft\CoachPoolBundle\Service\HubSpotClient;
use Koboldsoft\CoachPoolBundle\Service\NumberAllocator;
use Koboldsoft\CoachPoolBundle\Service\PoolPresentation;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

$field = 'hast_du_schon_einen_avgs_gutschein_oder_brauchst_du_unterstutzung_beim_antrag_';
foreach ([
    'Ja-AVGS Gutschein' => 'AVGS vorhanden',
    'Ja, Zusagen vom Jobcenter/Agentur für Arbeit' => 'Zusage vom Amt',
    'Ja, ich habe ihn beantragt, warte aber noch auf die Rückmeldung' => 'AVGS beantragt',
    'Nein, noch keine Zusagen/unsicher' => 'Förderung offen',
    'Ja, ich habe bereits einen AVGS' => 'AVGS vorhanden',
    'Ja, ich habe eine Zusage von Jobcenter / Agentur für Arbeit.' => 'Zusage vom Amt',
] as $value => $expected) {
    $p = PoolPresentation::forContact([$field => $value, 'coachingformat' => 'Online;Hybrid']);
    check($p['badge']['text'] === $expected, 'AVGS mapping: '.$value);
    check($p['format'] === 'Online / Hybrid', 'format normalized');
}
$p = PoolPresentation::forContact([$field => 'Ja, Zusagen vom Jobcenter/Agentur für Arbeit', 'gutscheingultigkeit' => '2020-01-01']);
check($p['badge']['text'] === 'Zusage vom Amt', 'stale expiry cannot replace promise');
$p = PoolPresentation::forContact([$field => 'Nein, noch keine Zusagen/unsicher', 'falls_du_noch_keinen_avgs_hast_hattest_du_bereits_kontakt_mit_deinerdeinem_sachbearbeiterin_zum_avgs' => 'Ja']);
check($p['badge']['text'] === 'Förderung offen', 'legacy field cannot contradict AVGS status');

foreach (['' => '42', '123' => '123'] as $contactOwner => $expected) {
    $task = [];
    $http = new MockHttpClient(static function ($method, $url, $options) use ($contactOwner, &$task) {
        if ($method === 'GET') { return jsonResponse(['properties' => ['hubspot_owner_id' => (string) $contactOwner]]); }
        $task = json_decode($options['body'], true);
        return jsonResponse(['id' => '55']);
    });
    (new HubSpotClient($http, 'test', '42'))->createTask('1', '2', 'coach@example.org', '07');
    check($task['properties']['hubspot_owner_id'] === $expected, 'owner first, fallback second');
}

$directory = sys_get_temp_dir().'/coach-pool-release-'.bin2hex(random_bytes(6));
$contacts = [
    '1' => ['pool_nummer' => '7', 'pool_status' => 'offen'],
    '2' => ['pool_nummer' => '', 'pool_status' => 'offen'],
    '3' => ['pool_nummer' => '09', 'pool_status' => 'freigegeben'],
    '4' => ['pool_nummer' => '98', 'pool_status' => 'freigegeben', 'archived' => true],
    '5' => ['pool_nummer' => '', 'pool_status' => 'freigegeben'],
    '6' => ['pool_nummer' => '', 'pool_status' => 'zurueck_im_pool'],
];
$writes = [];
$failOnce = true;
$http = new MockHttpClient(static function ($method, $url, $options) use (&$contacts, &$writes, &$failOnce) {
    if (preg_match('~/contacts/(\d+)~', $url, $match)) {
        $id = $match[1];
        if ($method === 'PATCH') {
            $number = json_decode($options['body'], true)['properties']['pool_nummer'];
            $writes[] = [$id, $number];
            if ($id === '2' && $failOnce) {
                $failOnce = false;
                return new MockResponse('{}', ['http_code' => 503]);
            }
            $contacts[$id]['pool_nummer'] = $number;
        }
        return jsonResponse(['id' => $id, 'properties' => $contacts[$id]]);
    }
    parse_str(parse_url($url, PHP_URL_QUERY), $query);
    $results = [];
    foreach ($contacts as $id => $p) {
        if ((!empty($p['archived'])) === ($query['archived'] === 'true')) {
            $results[] = ['id' => (string) $id, 'properties' => $p];
        }
    }
    return jsonResponse(['results' => $results]);
});
$allocator = new NumberAllocator(new HubSpotClient($http, 'test'), $directory);
try {
    fails(static fn () => $allocator->run(), 'HTTP 503');
    check($contacts[1]['pool_nummer'] === '07', 'single digits normalized');
    $state = json_decode(file_get_contents($directory.'/numbers.json'), true);
    check($state['reserved'][2] === 99, 'archived maximum considered and reservation durable before API');
    $allocator->run();
    check($contacts[2]['pool_nummer'] === '99' && $contacts[6]['pool_nummer'] === '100', 'retry uses same number, rollover to 100');
    check($contacts[5]['pool_nummer'] === '', 'closed unnumbered contact stays untouched');
    $count = count($writes);
    check($allocator->run() === 0 && count($writes) === $count, 'repeat run writes nothing');
    $lock = fopen($directory.'/numbers.lock', 'c');
    flock($lock, LOCK_EX);
    check($allocator->run() === 0, 'concurrent allocator cannot write');
    flock($lock, LOCK_UN);
    fclose($lock);
    $contacts[5]['pool_nummer'] = '99';
    fails(static fn () => $allocator->run(), 'Doppelte Anfrage-Nummer');
    check(count($writes) === $count, 'duplicate detected before any write');
    unset($contacts[5]);
    file_put_contents($directory.'/numbers.json', 'broken');
    try { $allocator->run(); throw new RuntimeException('corrupt journal accepted'); }
    catch (JsonException $e) { check(count($writes) === $count, 'corrupt journal fails closed'); }
} finally {
    foreach (glob($directory.'/*') ?: [] as $file) { unlink($file); }
    if (is_dir($directory)) { rmdir($directory); }
}
// Team mapping uses the actual Contao team label, never a numeric ID in HubSpot.
class TeamMappingConnection extends \Doctrine\DBAL\Connection
{
    public string $name = '';
    public function __construct() {}
    public function fetchOne(string $query, array $params = [], array $types = []) { return $this->name; }
}
$db = new TeamMappingConnection();
$listener = new \App\EventListener\DataContainer\MemberUpdateCallbackListener($db);
$member = (new ReflectionClass(\Contao\MemberModel::class))->newInstanceWithoutConstructor();
$member->vertriebsteam = 5;
$method = new ReflectionMethod($listener, 'hubSpotTeam');
$method->setAccessible(true);
foreach (['C-Pro' => 'C-Pro', 'C-Pro / Coaching Pro' => 'C-Pro', 'Coaching Pro' => 'C-Pro', 'COBIDA' => 'COBIDA', 'TWC' => 'TWC', 'Other team' => null] as $name => $expected) {
    $db->name = $name;
    check($method->invoke($listener, $member) === $expected, 'HubSpot team mapping: '.$name);
}
$member->vertriebsteam = 0;
check($method->invoke($listener, $member) === '', 'removing team clears HubSpot assignment');
check($container->get(NumberAllocator::class) instanceof NumberAllocator, 'allocator registered in compiled container');
check(strpos($html ?? '', 'RAW-FORM-SECRET') === false, 'release keeps raw data private');
// Exercise Symfony's real asset installer against a clean public directory.
class PoolAssetKernel extends \Symfony\Component\HttpKernel\Kernel
{
    public function registerBundles(): iterable { return [new \Koboldsoft\CoachPoolBundle\CoachPoolBundle()]; }
    public function registerContainerConfiguration(\Symfony\Component\Config\Loader\LoaderInterface $loader): void {}
    public function getBundles(): array { return iterator_to_array((function () { yield from $this->registerBundles(); })()); }
}
$assetDirectory = sys_get_temp_dir().'/coach-pool-assets-'.bin2hex(random_bytes(6));
$filesystem = new \Symfony\Component\Filesystem\Filesystem();
$filesystem->mkdir($assetDirectory);
$assetApplication = new class extends \Symfony\Component\Console\Application {
    public function getKernel() { return new PoolAssetKernel('prod', false); }
};
$assetCommand = new \Symfony\Bundle\FrameworkBundle\Command\AssetsInstallCommand($filesystem, dirname(__DIR__, 2));
$assetCommand->setApplication($assetApplication);
try {
    foreach ([[], ['--symlink' => true, '--relative' => true]] as $options) {
        $status = $assetCommand->run(
            new \Symfony\Component\Console\Input\ArrayInput(['target' => $assetDirectory] + $options),
            new \Symfony\Component\Console\Output\BufferedOutput()
        );
        check($status === 0, 'real Symfony assets installation succeeds');
        $installed = $assetDirectory.'/bundles/coachpool/css/coach-pool.css';
        check(is_file($installed) && strpos(file_get_contents($installed), '.coach-pool-view') !== false, 'stylesheet installed at module URL in clean public directory');
    }
    $moduleSource = file_get_contents(dirname(__DIR__, 2).'/src/Koboldsoft/CoachPoolBundle/coach-pool-bundle/src/Module/CoachPoolModule.php');
    check(strpos($moduleSource, "'bundles/coachpool/css/coach-pool.css'") !== false && strpos($moduleSource, 'files/themes/') === false, 'module loads the installed bundle asset');
} finally {
    $filesystem->remove($assetDirectory);
}
echo 'Release OK: '.$checks." checks passed\n";
