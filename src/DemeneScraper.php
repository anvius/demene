<?php

namespace App;

use App\Exceptions\ParsingException;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use DateTimeImmutable;
use Exception;

class DemeneScraper
{
    private const URL_BASE = 'https://www.demene.com';
    private const FORUM_URL = self::URL_BASE . '/discussions';
    private const PAUSE_BETWEEN_REQUESTS = 2;

    private const REGEX_FIND_THREADS = '/href="([^"]*\/discussion\/\d+\/lista-de-ventas-de-dominios-[^"]+)"/';
    private const REGEX_YEAR = '/<title>.*(\d{4}).*<\/title>/';
    private const REGEX_PAGES = '/(\d+)<\/a><\/li>\s*<li><a href="[^"]+">&#62;<\/a>/';
    private const REGEX_DOMAIN = '/([\w\d\-áéíóúñÁÉÍÓÚÑ]+)([\w\.]+)\s*(\*)?\s*\|\s*([A-Za-z€\$]*)?\s*([\d\.,]+)\s*([A-Za-z€\$]*)?\s*\|\s*([\w\d\-_,\.\sáéíóúñÁÉÍÓÚÑ]+)\s*\|\s*([\w\d\-_,\.áéíóúñÁÉÍÓÚÑ]+)/u';

    private Client $httpClient;
    private array $failedPages = [];

    public function __construct()
    {
        $this->httpClient = new Client([
            'base_uri' => self::URL_BASE,
            'timeout'  => 15.0,
            'headers' => ['User-Agent' => 'DemeneDomainScraper/4.0']
        ]);
    }

    public function discoverThreads(): array
    {
        $urlsToCrawl = [self::FORUM_URL];
        $processedUrls = [];
        $discoveredThreads = [];

        while (!empty($urlsToCrawl)) {
            $currentUrl = array_shift($urlsToCrawl);
            if (isset($processedUrls[$currentUrl])) continue;

            echo "Buscando hilos en: {$currentUrl}\n";
            $html = $this->fetchPage($currentUrl);
            if ($html === null) {
                $processedUrls[$currentUrl] = true;
                continue;
            }
            $processedUrls[$currentUrl] = true;

            if (!preg_match_all(self::REGEX_FIND_THREADS, $html, $matches)) continue;

            foreach ($matches[1] as $foundUrl) {
                $cleanUrl = $this->normalizeThreadUrl($foundUrl);
                if (isset($discoveredThreads[$cleanUrl])) continue;

                echo "  -> Hilo encontrado: {$cleanUrl}\n";
                $threadInfoHtml = $this->fetchPage($cleanUrl);
                if ($threadInfoHtml === null) continue;

                preg_match(self::REGEX_YEAR, $threadInfoHtml, $yearMatch);
                $year = isset($yearMatch[1]) ? (int)$yearMatch[1] : (int)date('Y');
                preg_match(self::REGEX_PAGES, $threadInfoHtml, $pagesMatch);
                $pagesCount = isset($pagesMatch[1]) ? (int)$pagesMatch[1] : 1;

                $discoveredThreads[$cleanUrl] = ['url' => $cleanUrl, 'year' => $year, 'pages' => $pagesCount];
                if (!isset($processedUrls[$cleanUrl])) {
                    $urlsToCrawl[] = $cleanUrl;
                }
            }
        }
        
        if (empty($discoveredThreads)) {
             throw new ParsingException("No se encontraron hilos de ventas en la página principal del foro. La estructura del sitio puede haber cambiado.");
        }

        return array_values($discoveredThreads);
    }

    private function normalizeThreadUrl(string $url): string
    {
        $url = preg_replace('/[\?#].*$/', '', $url);
        
        if (str_starts_with($url, '/')) {
            $url = self::URL_BASE . $url;
        } elseif (str_starts_with($url, 'http://')) {
            $url = str_replace('http://', 'https://', $url);
        } elseif (!str_starts_with($url, 'https://')) {
             $url = 'https://' . $url;
        }
        
        $url = preg_replace('/(\/discussion\/\d+)\/\d+(\/.*)/', '$1$2', $url);
        
        return rtrim($url, '/');
    }

    public function getDomainsFromPage(string $pageUrl, int $year): array
    {
        echo "\tScraping página: {$pageUrl}\n";
        $pageContent = $this->fetchPage($pageUrl);
        if ($pageContent === null) return [];
        
        $domainsOnPage = $this->parseDomainsFromHtml($pageContent, $year);
        echo "\t\tEncontrados: " . count($domainsOnPage) . " dominios.\n";
        return $domainsOnPage;
    }

    public function getFailedPages(): array
    {
        return array_keys($this->failedPages);
    }

    private function fetchPage(string $url): ?string
    {
        $retryDelays = [5, 15];
        $attempts = 0;

        while ($attempts <= count($retryDelays)) {
            try {
                if ($attempts > 0) {
                    $delay = $retryDelays[$attempts - 1];
                    echo "\t\tReintentando en {$delay} segundos...\n";
                    sleep($delay);
                }
                
                if ($attempts === 0) sleep(self::PAUSE_BETWEEN_REQUESTS);

                $response = $this->httpClient->get($url);
                return $response->getBody()->getContents();

            } catch (GuzzleException $e) {
                echo "\t\tError al obtener '$url' (Intento " . ($attempts + 1) . "): " . substr($e->getMessage(), 0, 150) . "...\n";
                $attempts++;
                if ($attempts > count($retryDelays)) {
                    echo "\t\tFallo definitivo al obtener '$url'. Se guardará para reintentar al final.\n";
                    $this->failedPages[$url] = true;
                    return null;
                }
            }
        }
        return null;
    }
    
    private function parseDomainsFromHtml(string $html, int $year): array
    {
        if (!preg_match_all(self::REGEX_DOMAIN, $html, $matches, PREG_SET_ORDER)) return [];

        $results = [];
        foreach ($matches as $match) {
            $monthStr = strtolower(trim($match[8]));
            $date = $this->convertDate($monthStr, $year);
            if (!$date) continue;

            $keyword = strtolower($match[1]);
            $domainName = $keyword . strtolower($match[2]);
            
            $longitud = mb_strlen($keyword, 'UTF-8');
            $esIdn = (idn_to_ascii($domainName, IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46) !== $domainName);
            $tieneNumeros = (bool) preg_match('/\d/', $keyword);
            $tieneGuiones = str_contains($keyword, '-');

            $results[] = new Domain(
                dominio: $domainName,
                keyword: $keyword,
                extension: strtolower($match[2]),
                isSpanish: ($match[3] !== '*'),
                precio: (int) preg_replace('/[\.,]/', '', $match[5]),
                moneda: $this->normalizeCurrency(strtolower($match[4] . $match[6])),
                plataforma: strtolower(preg_replace('/[\/\-\_]/', ',', $match[7])),
                fecha: $date,
                cadenaOriginal: $match[0],
                longitud: $longitud,
                esIdn: $esIdn,
                tieneNumeros: $tieneNumeros,
                tieneGuiones: $tieneGuiones
            );
        }
        return $results;
    }

    private function convertDate(string $month, int $year): ?DateTimeImmutable
    {
        $meses = ['enero' => 1, 'febrero' => 2, 'marzo' => 3, 'abril' => 4, 'mayo' => 5, 'junio' => 6, 'julio' => 7, 'agosto' => 8, 'septiembre' => 9, 'octubre' => 10, 'noviembre' => 11, 'diciembre' => 12];
        $monthNumber = $meses[mb_strtolower(trim($month), 'UTF-8')] ?? null;
        if ($monthNumber === null) return null;
        return new DateTimeImmutable("$year-$monthNumber-01");
    }

    private function normalizeCurrency(string $symbol): ?string
    {
        $currencies = ['eur' => ['eur', 'euros', 'euro', '€'], 'usd' => ['dolares', 'dolar', 'usd', 'u$d', 'dollares', 'dollar', 'dollars', '$']];
        foreach ($currencies as $code => $variations) {
            if (in_array($symbol, $variations, true)) return strtoupper($code);
        }
        return null;
    }
}
