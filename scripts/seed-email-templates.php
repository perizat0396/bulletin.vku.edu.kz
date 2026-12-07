<?php

/**
 * Тексты писем журнала из email-templates.json.
 *
 *   php /var/www/html/tools/seed-email-templates.php /var/www/html/tools/journals.json
 *   php /var/www/html/tools/seed-email-templates.php /var/www/html/tools/journals.json --dry-run
 */

require(dirname(__FILE__) . '/bootstrap.php');

use APP\facades\Repo;
use PKP\cliTool\CommandLineTool;
use PKP\db\DAORegistry;

class SeedEmailTemplatesTool extends CommandLineTool
{
    protected string $journalsPath;
    protected string $templatesPath;
    protected bool $dryRun = false;

    public function __construct($argv = [])
    {
        parent::__construct($argv);
        $args = array_values(array_filter($this->argv, fn ($a) => $a !== '--dry-run'));
        $this->dryRun = in_array('--dry-run', $this->argv, true);
        $this->journalsPath = $args[0] ?? (dirname(__FILE__) . '/journals.json');
        $this->templatesPath = $args[1] ?? (dirname(__FILE__) . '/email-templates.json');
    }

    public function usage()
    {
        echo "Прописывает журналам тексты писем.\n"
            . "\t{$this->scriptName} [journals.json] [email-templates.json] [--dry-run]\n";
    }

    public function execute()
    {
        $journals = json_decode(file_get_contents($this->journalsPath), true, 512, JSON_THROW_ON_ERROR);
        $templates = json_decode(file_get_contents($this->templatesPath), true, 512, JSON_THROW_ON_ERROR)['templates'];

        $dao = DAORegistry::getDAO('JournalDAO');
        $changed = $skipped = 0;

        foreach ($journals['journals'] as $row) {
            $journal = $dao->getByPath($row['path']);
            if (!$journal) {
                echo "  {$row['path']}: журнал не найден, пропуск\n";
                continue;
            }
            $contextId = $journal->getId();
            echo "{$row['path']}:\n";

            foreach ($templates as $key => $template) {
                $subject = [];
                $body = [];
                foreach (['ru', 'kk', 'en'] as $locale) {
                    $values = $this->values($journal, $row, $locale);
                    $subject[$locale] = strtr($template['subject'][$locale], $values);
                    $body[$locale] = strtr($template['body'][$locale], $values);
                }

                $existing = Repo::emailTemplate()->getByKey($contextId, $key);
                if (!$existing) {
                    echo "    {$key}: нет такого шаблона в этой версии OJS, пропуск\n";
                    continue;
                }

                // Сравнение нестрогое: порядок языков в сохранённом массиве
                // не совпадает с порядком в нашем файле.
                if ($existing->getData('subject') == $subject && $existing->getData('body') == $body) {
                    $skipped++;
                    continue;
                }

                if ($this->dryRun) {
                    echo "    {$key}: будет заменён\n";
                    $changed++;
                    continue;
                }

                // Если шаблон ещё стандартный, у него нет id: edit() заведёт
                // собственную запись журнала, не трогая общий текст OJS.
                Repo::emailTemplate()->edit($existing, [
                    'contextId' => $contextId,
                    'subject' => $subject,
                    'body' => $body,
                ]);
                echo "    {$key}: записан\n";
                $changed++;
            }
        }

        echo $this->dryRun
            ? "\nПроверка завершена, база не менялась. Изменений будет: {$changed}\n"
            : "\nГотово. Записано: {$changed}, уже совпадало: {$skipped}\n";
    }

    /**
     * Подстановки журнала: название и ссылки на его же страницы.
     */
    protected function values($journal, array $row, string $locale): array
    {
        $site = rtrim(\PKP\config\Config::getVar('general', 'base_url'), '/');
        $base = "{$site}/{$row['path']}/{$locale}";
        return [
            '{journal_name}' => $row['name'][$locale],
            '{guidelines_url}' => "{$base}/about/submissions",
            '{review_url}' => "{$base}/peer-review",
            '{contact_email}' => $row['contactEmail'],
        ];
    }
}

$tool = new SeedEmailTemplatesTool($argv ?? []);
$tool->execute();
