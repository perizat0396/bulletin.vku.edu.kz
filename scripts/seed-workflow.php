<?php
/**
 * Настраивает рабочий поток журнала: режим и сроки рецензирования, чек-лист
 * подачи, заявление о конфиденциальности, инструкцию рецензенту, типы файлов и
 * форму рецензии.
 *
 *   php /var/www/html/tools/seed-workflow.php /var/www/html/tools/workflow.json
 */

require(dirname(__FILE__) . '/bootstrap.php');

use APP\core\Application;
use APP\facades\Repo;
use PKP\cliTool\CommandLineTool;
use PKP\db\DAORegistry;
use PKP\reviewForm\ReviewFormElement;

class SeedWorkflowTool extends CommandLineTool
{
    protected string $jsonPath;

    public function __construct($argv = [])
    {
        parent::__construct($argv);
        $this->jsonPath = $this->argv[0] ?? (dirname(__FILE__) . '/workflow.json');
    }

    public function usage()
    {
        echo "Настраивает рабочий поток журнала.\n\t{$this->scriptName} [путь к workflow.json]\n";
    }

    public function execute()
    {
        $data = json_decode(file_get_contents($this->jsonPath), true);
        if (!$data) {
            echo "Не разобрался JSON: {$this->jsonPath}\n";
            exit(1);
        }

        $journalDao = DAORegistry::getDAO('JournalDAO');
        $journal = $journalDao->getByPath($data['journalPath']);
        if (!$journal) {
            echo "Журнал «{$data['journalPath']}» не найден\n";
            exit(1);
        }
        $contextId = $journal->getId();

        // --- 1. Настройки рецензирования и тексты ---
        $checklist = [];
        foreach ($data['checklist'] as $locale => $items) {
            $checklist[$locale] = '<ul>' . implode('', array_map(
                fn ($i) => '<li>' . htmlspecialchars($i, ENT_QUOTES, 'UTF-8') . '</li>',
                $items
            )) . '</ul>';
        }
        foreach ($data['settings'] as $key => $value) {
            $journal->setData($key, $value);
        }
        $journal->setData('submissionChecklist', $checklist);
        $journal->setData('reviewGuidelines', $data['reviewGuidelines']);
        $journalDao->updateObject($journal);
        echo "Настройки рецензирования и тексты сохранены\n";
        echo "  режим рецензирования: {$data['settings']['defaultReviewMode']} (2 = двойное слепое)\n";
        echo "  недель на рецензию: {$data['settings']['numWeeksPerReview']}, на ответ рецензента: {$data['settings']['numWeeksPerResponse']}\n";

        // --- 2. Типы файлов ---
        $genreDao = DAORegistry::getDAO('GenreDAO');
        $maxSeq = 0;
        foreach ($genreDao->getByContextId($contextId)->toArray() as $g) {
            $maxSeq = max($maxSeq, (int) $g->getSequence());
        }
        foreach ($data['genres'] as $row) {
            if ($genreDao->getByKey($row['key'], $contextId)) {
                echo "  тип файла {$row['key']}: уже есть\n";
                continue;
            }
            $genre = $genreDao->newDataObject();
            $genre->setContextId($contextId);
            $genre->setKey($row['key']);
            foreach ($row['name'] as $locale => $name) {
                $genre->setName($name, $locale);
            }
            $genre->setCategory($row['category']);
            $genre->setDependent($row['dependent']);
            $genre->setSupplementary($row['supplementary']);
            $genre->setRequired((bool) $row['required']);
            $genre->setEnabled(true);
            $genre->setSequence(++$maxSeq);
            $genreDao->insertObject($genre);
            echo "  тип файла {$row['key']} создан - {$row['name']['ru']}\n";
        }

        // --- 3. Форма рецензии ---
        $reviewFormDao = DAORegistry::getDAO('ReviewFormDAO');
        $elementDao = DAORegistry::getDAO('ReviewFormElementDAO');
        $rf = $data['reviewForm'];

        $existingForm = null;
        foreach ($reviewFormDao->getByAssocId(Application::getContextAssocType(), $contextId)->toArray() as $form) {
            if ($form->getTitle('ru') === $rf['title']['ru']) {
                $existingForm = $form;
                break;
            }
        }
        if ($existingForm) {
            $formId = $existingForm->getId();
            echo "  форма рецензии уже есть, пропуск\n";
        } else {
            $form = $reviewFormDao->newDataObject();
            $form->setAssocType(Application::getContextAssocType());
            $form->setAssocId($contextId);
            $form->setActive(1);
            $form->setSequence(1);
            foreach ($rf['title'] as $locale => $value) {
                $form->setTitle($value, $locale);
            }
            foreach ($rf['description'] as $locale => $value) {
                $form->setDescription($value, $locale);
            }
            $formId = $reviewFormDao->insertObject($form);

            $seq = 0;
            foreach ($rf['criteria'] as $criterion) {
                $el = $elementDao->newDataObject();
                $el->setReviewFormId($formId);
                $el->setSequence(++$seq);
                $el->setElementType(ReviewFormElement::REVIEW_FORM_ELEMENT_TYPE_RADIO_BUTTONS);
                $el->setRequired(1);
                $el->setIncluded(1);
                foreach ($criterion as $locale => $question) {
                    $el->setQuestion(mb_strtoupper(mb_substr($question, 0, 1)) . mb_substr($question, 1), $locale);
                    $el->setPossibleResponses($rf['options'][$locale], $locale);
                }
                $elementDao->insertObject($el);
            }

            foreach (['author' => [1, 1], 'editor' => [0, 0]] as $who => [$required, $included]) {
                $el = $elementDao->newDataObject();
                $el->setReviewFormId($formId);
                $el->setSequence(++$seq);
                $el->setElementType(ReviewFormElement::REVIEW_FORM_ELEMENT_TYPE_TEXTAREA);
                $el->setRequired($required);
                $el->setIncluded($included);
                foreach ($rf['comments'][$who] as $locale => $question) {
                    $el->setQuestion($question, $locale);
                }
                $elementDao->insertObject($el);
            }
            echo "  форма рецензии создана (id {$formId}), элементов: {$seq}\n";
        }

        $assigned = 0;
        foreach (Repo::section()->getCollector()->filterByContextIds([$contextId])->getMany() as $section) {
            if ($section->getData('isInactive') || (int) $section->getData('reviewFormId') === (int) $formId) {
                continue;
            }
            Repo::section()->edit($section, ['reviewFormId' => (int) $formId]);
            $assigned++;
        }
        echo "  форма назначена новым разделам: {$assigned}\n";

        echo "\nГотово\n";
    }
}

$tool = new SeedWorkflowTool($argv ?? []);
$tool->execute();
