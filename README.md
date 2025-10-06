# Demene Scraper

Demene Scraper es un script de línea de comandos escrito en PHP que rastrea los hilos de ventas de dominios publicados en Demene.com y vuelca la información obtenida en ficheros CSV. El proyecto se apoya en Guzzle para gestionar las peticiones HTTP y en expresiones regulares para interpretar el HTML del foro.

## Estructura del repositorio
- `run-scraper.php`: punto de entrada de la aplicación. Gestiona los argumentos CLI, controla los modos de ejecución (nuevo vs. actualización) y coordina el guardado del estado y la generación de CSV.
- `src/DemeneScraper.php`: componente que se encarga de descubrir hilos, navegar por sus páginas, descargar el contenido HTML e interpretar cada línea de venta para producir objetos `Domain`.
- `src/Domain.php`: value object que encapsula la información de cada dominio vendido y expone utilidades para serializar a CSV o a JSON (estado persistente).
- `src/ScraperState.php`: gestiona un fichero `var/state/scraper-state.json` con las páginas procesadas y los dominios encontrados. Permite reanudar ejecuciones o actualizar datos sin duplicados.
- `src/Exceptions/ParsingException.php`: excepción concreta para fallos al interpretar la estructura HTML.
- `data/`: ejemplo de CSV generados por años.
- `var/state/scraper-state.json`: ejemplo de estado guardado tras una ejecución.
- `composer.json`: declara la dependencia externa `guzzlehttp/guzzle` y el autoload PSR-4 bajo el namespace `App\\`.

No se incluye un árbol DDD formal ni un `Makefile`: la lógica está concentrada en las clases anteriores y las tareas se ejecutan directamente con PHP/Composer.

## Instalación
1. Asegura que tienes PHP 8.1 o superior con las extensiones `curl`, `json` y `mbstring` activadas.
2. Instala Composer si aún no está disponible en tu entorno.
3. Ejecuta en la raíz del proyecto:
   ```bash
   composer install
   ```
   Esto descargará Guzzle y generará el autoloader en `vendor/`.

## Uso
El script principal se ejecuta con PHP y admite varios modificadores:

```bash
php run-scraper.php --file=salida.csv [--update] [--split-by-year] [--year=2023] [--start-year=2020] [--end-year=2024]
```

Argumentos disponibles:
- `--file` (`-f`): ruta base del CSV de salida (obligatorio). El script crea el archivo y escribe la cabecera.
- `--update`: reutiliza `var/state/scraper-state.json` para continuar donde se dejó la última ejecución. Si no existe estado previo, el script avisa y finaliza.
- `--split-by-year`: genera un CSV independiente por cada año (`<base>_YYYY.csv`).
- `--year`: procesa únicamente el hilo del año indicado.
- `--start-year` / `--end-year`: acota el rango de años a procesar.
- `--help` (`-h`): muestra la ayuda incorporada.

### Flujo de trabajo real
1. `run-scraper.php` prepara el estado (`ScraperState`) y decide si borra o reutiliza la información existente.
2. Crea una instancia de `DemeneScraper`, que primero descubre los hilos válidos recorriendo la sección de discusiones del foro. Se normalizan las URL, se detecta el año asociado al hilo y el número estimado de páginas.
3. Para cada página, `DemeneScraper` descarga el HTML (con pequeños retardos y reintentos) y aplica expresiones regulares para extraer las líneas que representan ventas. Cada venta se transforma en un objeto `Domain`, calculando metadatos como longitud del dominio, presencia de números o guiones, y el timestamp de la fecha reportada.
4. `ScraperState` registra la página como procesada y acumula los dominios encontrados, escribiendo el JSON en disco tras cada página para garantizar que se pueda retomar el proceso en caso de fallos.
5. Una vez recorridos todos los hilos seleccionados, se eliminan duplicados simples (dominio + precio) y se generan los CSV solicitados.
6. Si hubo páginas que fallaron durante la descarga, el script realiza una segunda pasada de recuperación guardando cualquier dominio adicional encontrado.

Los CSV exportados contienen las columnas: `DOMINIO`, `KEYWORD`, `EXTENSION`, `PRECIO`, `MONEDA`, `FECHA_TIMESTAMP`, `ETIQUETAS`, `MERCADO_ESPAÑOL`, `LONGITUD`, `ES_IDN`, `TIENE_NUMEROS`, `TIENE_GUIONES`.

## Persistencia del estado
El estado se guarda por defecto en `var/state/scraper-state.json` en la raíz del proyecto. Este archivo incluye:
- `processed_pages`: URLs ya visitadas para evitar descargas redundantes.
- `domains`: listado de dominios serializados con todos sus atributos.

Puedes mover el archivo a otra ubicación modificando la constante `STATE_FILE` en `run-scraper.php` o ajustando el flujo a tus necesidades.

## Manejo de errores
- Fallos de red (`GuzzleHttp\Exception\ConnectException`) muestran un mensaje descriptivo y finalizan con código 1.
- Cambios inesperados en el HTML lanzan `ParsingException` con un mensaje guía para revisar las expresiones regulares.
- Errores HTTP (`RequestException`) informan del código de estado y la URL afectada.
- Cualquier excepción no controlada se muestra con mensaje, fichero y línea para facilitar el diagnóstico.

## Estado del proyecto
- No se incluyen pruebas automatizadas en el repositorio actual.
- No hay scripts de calidad ni hooks configurados.
- El código está organizado en pocas clases y prioriza la funcionalidad del scraper por encima de una arquitectura por capas formal.

## Licencia
Distribuido bajo la licencia MIT. Consulta el archivo `LICENSE` para más detalles.
