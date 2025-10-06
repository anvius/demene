<?php

namespace App;

class ScraperState
{
    private array $processedPages = [];
    private array $domains = [];

    public function __construct(private readonly string $filePath)
    {
        if (file_exists($this->filePath)) {
            $this->load();
        }
    }

    public function load(): void
    {
        $content = file_get_contents($this->filePath);
        if (empty($content)) return;

        $data = json_decode($content, true);
        $this->processedPages = $data['processed_pages'] ?? [];
        // Usamos el método de construcción correcto
        $this->domains = array_map(fn($d) => Domain::fromStateArray($d), $data['domains'] ?? []);
    }

    public function save(): void
    {
        $data = [
            'processed_pages' => $this->processedPages,
            // Usamos el método de serialización correcto
            'domains' => array_map(fn(Domain $d) => $d->toStateArray(), $this->domains)
        ];
        file_put_contents($this->filePath, json_encode($data, JSON_PRETTY_PRINT));
    }

    public function isProcessed(string $url): bool
    {
        return isset($this->processedPages[$url]);
    }

    public function addProcessedPage(string $url): void
    {
        $this->processedPages[$url] = true;
    }

    public function getDomains(): array
    {
        return $this->domains;
    }

    public function addDomains(array $newDomains): void
    {
        $this->domains = array_merge($this->domains, $newDomains);
    }
    
    public function reset(): void
    {
        $this->processedPages = [];
        $this->domains = [];
        if (file_exists($this->filePath)) {
            unlink($this->filePath);
        }
    }
}
