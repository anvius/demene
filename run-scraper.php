<?php

require 'vendor/autoload.php';

use App\DemeneScraper;
use App\Domain;
use App\Exceptions\ParsingException;
use App\ScraperState;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;

const STATE_FILE = __DIR__ . '/var/state/scraper-state.json';

$stateDirectory = dirname(STATE_FILE);
if (!is_dir($stateDirectory)) {
    if (!mkdir($stateDirectory, 0777, true) && !is_dir($stateDirectory)) {
        echo "Error: No se pudo crear el directorio para el estado en '{$stateDirectory}'.\n";
        exit(1);
    }
}

function display_help()
{
    echo <<<HELP
    Demene.com Domain Sales Scraper
    Extrae información de dominios vendidos de los foros de Demene.com y la guarda en un CSV.

    Uso:
      php run-scraper.php --file=<fichero.csv> [opciones]
      php run-scraper.php -h | --help

    Opciones:
      -f, --file=<path>     Ruta base del fichero CSV de salida (obligatorio).
      --year=<año>          Extraer dominios únicamente de un año específico.
      --start-year=<año>    Extraer dominios a partir de este año (incluido).
      --end-year=<año>      Extraer dominios hasta este año (incluido).
      --update              Actualiza la base de datos existente con los últimos datos.
      --split-by-year       Crea un fichero CSV por cada año (ej: base_2023.csv).
      -h, --help            Muestra esta ayuda.

    Modos de ejecución:
      - Ejecución completa (por defecto): Inicia un scrapeo desde cero. Borra datos anteriores.
        php run-scraper.php --file=dominios.csv

      - Modo Actualización: Carga los datos existentes y solo busca contenido nuevo.
        php run-scraper.php --file=dominios.csv --update

    HELP;
    exit(0);
}

// --- MANEJO DE ARGUMENTOS ---
$options = getopt("hf:", ["help", "file:", "year::", "start-year::", "end-year::", "update", "split-by-year"]);

if (isset($options['h']) || isset($options['help']) || $argc === 1) {
    display_help();
}

$outputFile = $options['f'] ?? $options['file'] ?? null;
if (!$outputFile) {
    echo "Error: El parámetro --file es obligatorio.\nUsa --help para más información.\n";
    exit(1);
}

$state = new ScraperState(STATE_FILE);
$updateMode = isset($options['update']);
$startYear = isset($options['start-year']) ? (int)$options['start-year'] : null;
$endYear = isset($options['end-year']) ? (int)$options['end-year'] : null;
$filterYear = isset($options['year']) ? (int)$options['year'] : null;

// --- LÓGICA DE INICIO ---
if ($updateMode) {
    if (!file_exists(STATE_FILE) || count($state->getDomains()) === 0) {
        echo "Error: El modo --update requiere un fichero de estado ('var/state/scraper-state.json') con datos previos.\n";
        echo "Ejecuta el script una vez sin --update para generar la base de datos inicial.\n";
        exit(1);
    }
    
    $lastYearInState = 0;
    foreach ($state->getDomains() as $domain) {
        $year = (int)$domain->fecha->format('Y');
        if ($year > $lastYearInState) $lastYearInState = $year;
    }
    $startYear = $lastYearInState > 0 ? $lastYearInState : 2000;
    
    echo "Iniciando modo de actualización. Se buscarán datos nuevos a partir del año {$startYear}.\n";
    echo count($state->getDomains()) . " dominios ya recuperados.\n";
} else {
    echo "Iniciando un nuevo scrapeo. Borrando estado anterior...\n";
    $state->reset();
}

$splitByYear = isset($options['split-by-year']);

// --- BLOQUE PRINCIPAL TRY/CATCH ---
try {
    $scraper = new DemeneScraper();
    
    echo "Descubriendo hilos de ventas...\n";
    $threads = $scraper->discoverThreads();
    echo "Se encontraron " . count($threads) . " hilos de ventas en total.\n\n";

    foreach ($threads as $thread) {
        $threadYear = $thread['year'];
        if (($filterYear && $threadYear != $filterYear) || ($startYear && $threadYear < $startYear) || ($endYear && $threadYear > $endYear)) {
            continue;
        }

        echo "Revisando hilo del año: {$thread['year']} ({$thread['pages']} páginas)\n";
        
        for ($i = 1; $i <= $thread['pages']; $i++) {
            $baseUrl = $thread['url'];
            $pageUrl = $baseUrl;
            if ($i > 1) {
                $pattern = '/(\/discussion\/\d+)(\/.*)/';
                if (preg_match($pattern, $baseUrl)) {
                     $pageUrl = preg_replace($pattern, '$1/' . $i . '$2', $baseUrl, 1);
                } else {
                    echo "\tAlerta: No se pudo generar la URL de la página {$i} para el hilo {$baseUrl}. Saltando.\n";
                    continue;
                }
            }
            
            if ($state->isProcessed($pageUrl)) {
                echo "\tPágina ya procesada: {$pageUrl}. Saltando.\n";
                continue;
            }

            $domainsOnPage = $scraper->getDomainsFromPage($pageUrl, $thread['year']);
            if (!empty($domainsOnPage)) {
                 $state->addDomains($domainsOnPage);
            }
            
            $state->addProcessedPage($pageUrl);
            $state->save();
        }
    }
    
    $failedPages = $scraper->getFailedPages();
    if (!empty($failedPages)) {
        echo "\n--- Iniciando fase de recuperación para " . count($failedPages) . " páginas fallidas ---\n";
        foreach($failedPages as $pageUrl) {
            $year = null;
            foreach ($threads as $thread) {
                if (str_contains($pageUrl, $thread['url'])) {
                    $year = $thread['year'];
                    break;
                }
            }
            if ($year) {
                sleep(10);
                $domainsOnPage = $scraper->getDomainsFromPage($pageUrl, $year);
                if (!empty($domainsOnPage)) {
                    $state->addDomains($domainsOnPage);
                    $state->save();
                }
            }
        }
        echo "--- Fin de la fase de recuperación ---\n\n";
    }

    $allDomains = $state->getDomains();
    if (empty($allDomains)) {
        echo "No se encontraron dominios para los filtros especificados. Finalizando.\n";
        exit(0);
    }
    
    $uniqueDomains = [];
    $seen = [];
    foreach ($allDomains as $domain) {
        $hash = $domain->dominio . '|' . $domain->precio;
        if (!isset($seen[$hash])) {
            $uniqueDomains[] = $domain;
            $seen[$hash] = true;
        }
    }
    
    echo "Total de dominios únicos encontrados: " . count($uniqueDomains) . "\n";
    $csvHeader = ['DOMINIO', 'KEYWORD', 'EXTENSION', 'PRECIO', 'MONEDA', 'FECHA_TIMESTAMP', 'ETIQUETAS', 'MERCADO_ESPAÑOL', 'LONGITUD', 'ES_IDN', 'TIENE_NUMEROS', 'TIENE_GUIONES'];

    if ($splitByYear) {
        echo "Generando ficheros CSV por año...\n";
        $domainsByYear = [];
        foreach ($uniqueDomains as $domain) {
            $year = $domain->fecha->format('Y');
            $domainsByYear[$year][] = $domain;
        }
        $path_info = pathinfo($outputFile);
        $baseName = $path_info['filename'];
        $dirName = $path_info['dirname'] === '.' ? '' : $path_info['dirname'] . '/';

        foreach ($domainsByYear as $year => $domains) {
            $fileName = "{$dirName}{$baseName}_{$year}.csv";
            echo "Escribiendo " . count($domains) . " dominios en {$fileName}\n";
            $csvHandle = fopen($fileName, 'w');
            fputcsv($csvHandle, $csvHeader);
            foreach ($domains as $domain) {
                fputcsv($csvHandle, $domain->toCsvArray());
            }
            fclose($csvHandle);
        }
    } else {
        echo "Generando fichero CSV único en '$outputFile'...\n";
        $csvHandle = fopen($outputFile, 'w');
        fputcsv($csvHandle, $csvHeader);
        foreach ($uniqueDomains as $domain) {
           fputcsv($csvHandle, $domain->toCsvArray());
        }
        fclose($csvHandle);
    }

    echo "¡Proceso completado con éxito!\n";

} catch (ConnectException $e) {
    echo "\n[ERROR DE RED]\nNo se pudo conectar con Demene.com.\nPor favor, comprueba tu conexión a internet y que el sitio web esté accesible.\n";
    exit(1);
} catch (ParsingException $e) {
    echo "\n[ERROR DE PARSEO]\nNo se pudo procesar la estructura de la página de Demene.com.\nEs posible que el diseño del sitio web haya cambiado y el scraper necesite una actualización.\nDetalle: " . $e->getMessage() . "\n";
    exit(1);
} catch (RequestException $e) {
    echo "\n[ERROR DE PETICIÓN HTTP]\nOcurrió un error al intentar acceder a una página en Demene.com.\n";
    if ($e->hasResponse()) {
        echo "Código de estado: " . $e->getResponse()->getStatusCode() . "\n";
    }
    echo "URL: " . $e->getRequest()->getUri() . "\n";
    exit(1);
} catch (\Exception $e) {
    echo "\n[ERROR INESPERADO]\nHa ocurrido un error no controlado durante la ejecución del script.\nMensaje: " . $e->getMessage() . "\nFichero: " . $e->getFile() . " en línea: " . $e->getLine() . "\n";
    exit(1);
}
