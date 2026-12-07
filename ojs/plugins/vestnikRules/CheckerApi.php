<?php

/**
 * @file plugins/generic/vestnikRules/CheckerApi.php
 *
 * Интерфейс к контейнеру автопроверки статей (checker). В тестах подменяется.
 */

namespace APP\plugins\generic\vestnikRules;

interface CheckerApi
{
    /**
     * Отправить DOCX на проверку.
     *
     * @param array $meta section, locale, redact_terms
     * @return string идентификатор проверки
     * @throws PrecheckUnavailable если checker недоступен
     */
    public function submit(string $filePath, array $meta): string;

    /**
     * @return array{state: string, report: ?array}
     * @throws PrecheckUnavailable
     */
    public function fetch(string $checkId): array;
}
