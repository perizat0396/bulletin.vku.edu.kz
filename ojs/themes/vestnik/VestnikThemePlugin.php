<?php

/**
 * @file plugins/themes/vestnik/VestnikThemePlugin.php
 *
 * Тема оформления журнала «Вестник ВКУ имени С. Аманжолова».
 *
 * @class VestnikThemePlugin
 */

namespace APP\plugins\themes\vestnik;

use APP\core\Application;
use APP\facades\Repo;
use Illuminate\Support\Facades\DB;
use PKP\facades\Locale;
use PKP\core\PKPPageRouter;
use PKP\core\PKPRequest;
use PKP\db\DAORegistry;
use PKP\decision\Decision;
use PKP\plugins\Hook;
use PKP\submission\PKPSubmission;

class VestnikThemePlugin extends \PKP\plugins\ThemePlugin
{
    /**
     * Регистрация темы. Вызывается для активной темы и всех её родителей.
     */
    public function init()
    {
        // Наследуем стандартную тему целиком.
        $this->setParent('defaultthemeplugin');

        // Шрифт сайта - Onest из нашей темы (styles/onest.less).
        $this->removeStyle('font');
        $this->modifyStyle('stylesheet', [
            'addLessVariables' => '@font: "Onest", -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif; @font-heading: @font; @font-site-title: @font; @rem: 16px;',
        ]);

        // Отдельный URL избавляет браузер от старой закэшированной сборки
        // стандартной темы при переключении журнала на нашу тему.
        $assetVersion = 'vestnik-v107';
        $this->addStyle($assetVersion, 'styles/index.less');
        $this->addScript('vestnik-navigation-a11y', 'js/navigation-a11y.js?v=' . $assetVersion);
        $this->addScript('vestnik-header', 'js/vestnik-header.js?v=' . $assetVersion);
        $this->addScript('vestnik-a11y', 'js/vestnik-a11y.js?v=' . $assetVersion);
        $this->addScript('vestnik-enhance', 'js/vestnik-enhance.js?v=' . $assetVersion);

        // Главная страница журнала показывает разделы и последние выпуски,
        // которых в стандартном шаблоне нет. Данные для них кладём сюда.
        Hook::add('TemplateManager::display', $this->addJournalIndexData(...));
        Hook::add('TemplateManager::display', $this->addBrandIcons(...));
        // Дата словами в шаблонах: {$date|vestnik_date} - «11 ноября 2026».
        Hook::add('TemplateManager::display', $this->registerDateModifier(...));
        // Страница объявления: другие объявления журнала под текстом.
        Hook::add('TemplateManager::display', $this->addOtherAnnouncements(...));
        Hook::add('TemplateManager::display', $this->addPublicDescription(...));
        Hook::add('TemplateManager::display', $this->addSocialTags(...));
        Hook::add('TemplateManager::display', $this->addIssuePagesData(...));
        // Страница статьи: сведения строкой под названием.
        Hook::add('TemplateManager::display', $this->addArticlePageData(...));
        // Поиск только по году или серии, без слов и автора.
        Hook::add('SubmissionSearch::retrieveResults', $this->searchByFiltersOnly(...));
        // Строка сведений и «Цитировать» у результата поиска (search.tpl).
        Hook::add('Templates::Vestnik::SearchResult', $this->addSearchResultFacts(...));
        Hook::add('PKPApplication::execute::catch', $this->renderNotFound(...));
        // Убранные из меню страницы - постоянной переадресацией на замену.
        // Раньше модуля Static Pages, который иначе показал бы старую страницу.
        Hook::add('LoadHandler', $this->redirectRetiredPages(...), Hook::SEQUENCE_CORE);
        Hook::add('SitemapHandler::createJournalSitemap', $this->addJournalSitemapPages(...));

        // В содержании выпуска: DOI и язык статьи - перед счётчиками.
        Hook::add('Templates::Issue::Issue::Article', $this->addSummaryFacts(...));
        // Просмотры и скачивания: в содержании выпуска и на странице статьи.
        Hook::add('Templates::Issue::Issue::Article', $this->addArticleMetrics(...));
        Hook::add('Templates::Article::Details', $this->addArticleMetrics(...));
        // Под аннотацией - другие статьи того же выпуска.
        Hook::add('Templates::Article::Main', $this->addIssueArticles(...));
        // Размер файла на кнопках PDF (вызов из galley_link.tpl темы).
        Hook::add('Templates::Vestnik::GalleySize', $this->addGalleySize(...));
        // «Поделиться» в справочной колонке статьи.
        Hook::add('Templates::Article::Details', $this->addArticleShare(...));
        // Язык статьи и скачивания по месяцам - в справочной колонке,
        // другие статьи авторов - под статьями выпуска.
        Hook::add('Templates::Article::Details', $this->addArticleFacts(...));
        Hook::add('Templates::Article::Main', $this->addAuthorArticles(...));
    }

    /**
     * Страницы, убранные из меню, ведут на замену постоянной переадресацией
     * (301): старые ссылки и поисковики попадают на нужную страницу на том же
     * языке.
     */
    public function redirectRetiredPages(string $hookName, array $args): bool
    {
        $retired = [
            'aims-and-scope' => ['about', null],
            'originality-check' => ['editorial-policy', null],
            'reviewer-instructions' => ['peer-review', null],
            'how-to-submit' => ['about', 'submissions'],
            'information/authors' => ['about', 'submissions'],
        ];
        $page = (string) ($args[0] ?? '');
        $op = (string) ($args[1] ?? '');
        if (isset($retired["{$page}/{$op}"])) {
            $page = "{$page}/{$op}";
        }
        if (!isset($retired[$page])) {
            return false;
        }
        $request = Application::get()->getRequest();
        if (!$request->getContext()) {
            return false;
        }
        [$targetPage, $targetOp] = $retired[$page];
        $url = $request->getDispatcher()->url($request, Application::ROUTE_PAGE, null, $targetPage, $targetOp);
        header('Location: ' . $url, true, 301);
        exit;
    }

    /**
     * Страница статьи: дата публикации словами, язык статьи и просмотры со
     * скачиваниями для строки сведений под названием (article_details.tpl
     * темы).
     */
    public function addArticlePageData(string $hookName, array $args): int
    {
        if (($args[1] ?? null) !== 'frontend/pages/article.tpl') {
            return Hook::CONTINUE;
        }
        $templateManager = $args[0];
        $article = $templateManager->getTemplateVars('article');
        $first = $templateManager->getTemplateVars('firstPublication') ?: $templateManager->getTemplateVars('publication');
        if (!$article) {
            return Hook::CONTINUE;
        }
        $date = $first ? (string) $first->getData('datePublished') : '';
        $stats = $this->submissionStats($article->getId());
        $templateManager->assign([
            'vestnikArticleDate' => $date ? $this->dayMonth(new \DateTimeImmutable($date), true) : '',
            'vestnikArticleLanguage' => $article->getData('locale') ? $this->languageName((string) $article->getData('locale')) : '',
            'vestnikArticleStats' => ($stats['views'] || $stats['downloads']) ? $stats : null,
        ]);
        return Hook::CONTINUE;
    }

    /**
     * Справочная колонка статьи: график скачиваний за 12 месяцев, если статью
     * уже скачивали.
     */
    public function addArticleFacts(string $hookName, array $args): bool
    {
        $smarty = $args[1];
        $output = &$args[2];
        $article = $smarty->getTemplateVars('article');
        if (!$article) {
            return false;
        }
        $e = fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');

        $downloads = DB::table('metrics_submission')
            ->where('submission_id', $article->getId())
            ->where('assoc_type', Application::ASSOC_TYPE_SUBMISSION_FILE)
            ->where('date', '>=', $this->lastMonths()[0] . '-01')
            ->groupByRaw('substr(date, 1, 7)')
            ->selectRaw('substr(date, 1, 7) as month, sum(metric) as total')
            ->pluck('total', 'month')
            ->all();
        if (array_sum($downloads) > 0) {
            $series = $this->monthSeries($downloads, $this->lastMonths());
            $title = __('plugins.themes.vestnik.charts.downloads');
            $output .= '<figure class="item vestnik_chart vestnik_article_downloads">'
                . '<figcaption>' . $e($title) . '</figcaption>'
                . $this->monthChartSvg($series, 'bar', $title, 340, 150)
                . $this->monthChartTable($series, $title)
                . '</figure>';
        }
        return false;
    }

    /**
     * «Другие статьи автора»: опубликованные статьи всех пяти серий, где среди
     * авторов есть кто-то из авторов этой статьи.
     */
    public function addAuthorArticles(string $hookName, array $args): bool
    {
        $smarty = $args[1];
        $output = &$args[2];
        $article = $smarty->getTemplateVars('article');
        $publication = $smarty->getTemplateVars('publication');
        if (!$article || !$publication) {
            return false;
        }

        $emails = [];
        $orcids = [];
        foreach ($publication->getData('authors') ?? [] as $author) {
            if ($author->getEmail()) {
                $emails[] = mb_strtolower(trim($author->getEmail()));
            }
            if ($author->getData('orcid')) {
                $orcids[] = (string) $author->getData('orcid');
            }
        }
        if (!$emails && !$orcids) {
            return false;
        }

        $orcidPublications = $orcids
            ? DB::table('author_settings as s')
                ->join('authors as a', 'a.author_id', '=', 's.author_id')
                ->where('s.setting_name', 'orcid')
                ->whereIn('s.setting_value', $orcids)
                ->pluck('a.publication_id')
                ->all()
            : [];
        $rows = DB::table('submissions as sub')
            ->join('publications as p', 'p.publication_id', '=', 'sub.current_publication_id')
            ->join('authors as a', 'a.publication_id', '=', 'p.publication_id')
            ->where('sub.status', PKPSubmission::STATUS_PUBLISHED)
            ->where('sub.submission_id', '!=', $article->getId())
            ->where(function ($query) use ($emails, $orcidPublications) {
                if ($emails) {
                    $query->orWhereIn(DB::raw('lower(a.email)'), $emails);
                }
                if ($orcidPublications) {
                    $query->orWhereIn('p.publication_id', $orcidPublications);
                }
            })
            ->groupBy('sub.submission_id', 'p.date_published')
            ->orderByDesc('p.date_published')
            ->orderByDesc('sub.submission_id')
            ->limit(50)
            ->pluck('sub.submission_id');
        if ($rows->isEmpty()) {
            return false;
        }
        // Самые читаемые сверху, при равенстве - новые.
        $views = DB::table('metrics_submission')
            ->whereIn('submission_id', $rows->all())
            ->where('assoc_type', Application::ASSOC_TYPE_SUBMISSION)
            ->groupBy('submission_id')
            ->selectRaw('submission_id, sum(metric) as total')
            ->pluck('total', 'submission_id');
        $rows = $rows->sortByDesc(fn ($id) => (int) ($views[$id] ?? 0))->take(5)->values();

        $request = Application::get()->getRequest();
        $dispatcher = $request->getDispatcher();
        $currentContextId = $article->getData('contextId');
        $journals = [];
        $e = fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
        $items = '';
        foreach ($rows as $submissionId) {
            $submission = Repo::submission()->get((int) $submissionId);
            $other = $submission?->getCurrentPublication();
            if (!$other) {
                continue;
            }
            $contextId = (int) $submission->getData('contextId');
            $journals[$contextId] ??= DAORegistry::getDAO('JournalDAO')->getById($contextId);
            $journal = $journals[$contextId];
            if (!$journal) {
                continue;
            }
            $url = $dispatcher->url($request, Application::ROUTE_PAGE, $journal->getPath(), 'article', 'view', [$submission->getBestId()]);
            $authors = trim((string) $other->getShortAuthorString());
            // Статья другой серии: подписываем серию, иначе ссылка уводит
            // в другой журнал без предупреждения.
            $series = $contextId !== (int) $currentContextId
                ? '<span class="vestnik_issue_articles__journal">' . $e($this->splitTitle((string) $journal->getLocalizedName())['series'] ?: $journal->getLocalizedName()) . '</span>'
                : '';
            $otherIssue = $other->getData('issueId') ? Repo::issue()->get((int) $other->getData('issueId')) : null;
            $meta = array_filter([
                $otherIssue ? $otherIssue->getIssueIdentification(['showTitle' => false]) : '',
                __('plugins.themes.vestnik.metrics.views') . ': ' . (int) ($views[$submissionId] ?? 0),
            ]);
            $items .= '<li><a href="' . $e($url) . '">' . $e(html_entity_decode(strip_tags((string) $other->getLocalizedFullTitle(null, 'html')), ENT_QUOTES | ENT_HTML5, 'UTF-8')) . '</a>'
                . ($authors !== '' ? '<span class="vestnik_issue_articles__authors">' . $e($authors) . '</span>' : '')
                . $series
                . '<span class="vestnik_issue_articles__meta"><span>' . implode('</span><span>', array_map($e, $meta)) . '</span></span>'
                . '</li>';
        }
        if ($items === '') {
            return false;
        }
        $output .= '<section class="item vestnik_issue_articles vestnik_author_articles" aria-labelledby="vestnikAuthorArticles">'
            . '<h2 class="label" id="vestnikAuthorArticles">' . $e(__('plugins.themes.vestnik.article.authorArticles')) . '</h2>'
            . '<ol>' . $items . '</ol></section>';
        return false;
    }

    /**
     * Содержание выпуска: под авторами - DOI и язык статьи.
     */
    public function addSummaryFacts(string $hookName, array $args): bool
    {
        $smarty = $args[1];
        $output = &$args[2];
        $article = $smarty->getTemplateVars('article');
        $publication = $article?->getCurrentPublication();
        if (!$article || !$publication) {
            return false;
        }
        $e = fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
        $parts = [];
        $doi = $publication->getData('doiObject');
        if ($doi && $doi->getResolvingUrl()) {
            $parts[] = '<span class="vestnik_summary_facts__doi">DOI: <a href="' . $e($doi->getResolvingUrl()) . '">' . $e($doi->getData('doi')) . '</a></span>';
        }
        if ($article->getData('locale')) {
            $parts[] = '<span>' . $e(__('plugins.themes.vestnik.article.language')) . ': ' . $e($this->languageName((string) $article->getData('locale'))) . '</span>';
        }
        if ($parts) {
            $output .= '<div class="vestnik_summary_facts">' . implode('', $parts) . '</div>';
        }
        return false;
    }

    /**
     * Своя страница для несуществующих адресов.
     */
    // Этот хук, в отличие от остальных, передаёт аргументы по именам, а не
    // массивом: ядро вызывает callback как renderNotFound(hook, throwable:).
    public function renderNotFound(string $hookName, \Throwable $throwable): int
    {
        if (!$throwable instanceof \Symfony\Component\HttpKernel\Exception\NotFoundHttpException) {
            return Hook::CONTINUE;
        }

        $page = dirname(__FILE__) . '/assets/404.html';
        if (!is_readable($page)) {
            return Hook::CONTINUE;
        }

        if (!headers_sent()) {
            header('HTTP/1.1 404 Not Found');
            header('Content-Type: text/html; charset=utf-8');
        }
        readfile($page);

        // Выходим сразу: ядро после обработчика всё равно допечатывает свою
        // строку «404 Not Found», и она оказывалась под нашей страницей.
        exit;
    }

    /**
     * Данные первой страницы портала: факты строкой («5 серий, 30 разделов, N
     * статей») и сведения о каждой серии - ISSN, последний выпуск, число
     * статей.
     *
     * @return array{vestnikPortalFacts: array<string, int>, vestnikPortalSeries: array<int, array<string, mixed>>}
     */
    protected function portalData(): array
    {
        $request = Application::get()->getRequest();
        $dispatcher = $request->getDispatcher();
        $journalIds = [];
        $series = [];
        $journals = DAORegistry::getDAO('JournalDAO')->getAll(true);
        while ($journal = $journals->next()) {
            $journalIds[] = $journal->getId();
            $latest = Repo::issue()->getCollector()
                ->filterByContextIds([$journal->getId()])
                ->filterByPublished(true)
                ->orderBy(Repo::issue()->getCollector()::ORDERBY_PUBLISHED_ISSUES)
                ->limit(1)
                ->getMany()
                ->first();
            $series[$journal->getId()] = [
                'latest' => $latest ? (string) $latest->getIssueIdentification(['showTitle' => false]) : '',
                'latestUrl' => $latest ? $dispatcher->url($request, Application::ROUTE_PAGE, $journal->getPath(), 'issue', 'view', [$latest->getBestIssueId()]) : '',
                'articles' => DB::table('submissions')
                    ->where('context_id', $journal->getId())
                    ->where('status', PKPSubmission::STATUS_PUBLISHED)
                    ->count(),
            ];
        }

        $facts = [
            'series' => count($journalIds),
            'sections' => $journalIds ? DB::table('sections')
                ->whereIn('journal_id', $journalIds)
                ->where('is_inactive', 0)
                ->where('editor_restricted', 0)
                ->count() : 0,
            'articles' => array_sum(array_column($series, 'articles')),
        ];

        return ['vestnikPortalFacts' => $facts, 'vestnikPortalSeries' => $series];
    }

    /**
     * Блок издательства для подвала портала: тот же, что в подвале серий
     * (настройка журнала pageFooter, последний блок - «Издательство «Берел»» с
     * адресом и телефоном).
     */
    protected function publisherBlock(): string
    {
        $journals = DAORegistry::getDAO('JournalDAO')->getAll(true);
        while ($journal = $journals->next()) {
            $footer = (string) $journal->getLocalizedData('pageFooter');
            if (preg_match_all('#<div>\s*<strong>.*?</div>#su', $footer, $blocks) && count($blocks[0]) > 1) {
                return end($blocks[0]);
            }
        }
        return '';
    }

    /**
     * Данные карточки «Выходные данные»: название на трёх языках, график
     * номеров и адреса.
     */
    protected function imprintData(\PKP\context\Context $context): array
    {
        $names = [];
        foreach (['kk', 'ru', 'en'] as $locale) {
            $name = trim((string) $context->getName($locale));
            if ($name !== '') {
                $names[$locale] = $name;
            }
        }

        return [
            'names' => $names,
            'schedule' => $this->issueSchedule(),
            'addresses' => $this->footerBlocks($context),
        ];
    }

    /**
     * Блоки подвала журнала (pageFooter) на языке страницы: «Редакция журнала»,
     * «Издательство «Берел»».
     */
    protected function footerBlocks(\PKP\context\Context $context): array
    {
        $blocks = [];
        $footer = (string) $context->getLocalizedData('pageFooter');
        if (preg_match_all('#<div>\s*<strong>(.*?)</strong>(.*?)</div>#su', $footer, $found, PREG_SET_ORDER)) {
            foreach ($found as $block) {
                preg_match_all('#<p>(.*?)</p>#su', $block[2], $lines);
                if ($lines[1]) {
                    $blocks[] = ['title' => trim(strip_tags($block[1])), 'lines' => $lines[1]];
                }
            }
        }
        return $blocks;
    }

    /**
     * Данные «Контактов»: блоки подвала строками «подпись - значение»
     * («Адрес: ...» -> «Адрес» и значение, строка с почтой -> «E-mail»),
     * контактное лицо, если в OJS указан человек, а не «Редакция журнала»,
     * и признак, что почта поддержки совпадает с почтой редакции.
     */
    protected function contactData(\PKP\context\Context $context): array
    {
        $blocks = [];
        foreach ($this->footerBlocks($context) as $block) {
            $rows = [];
            foreach ($block['lines'] as $line) {
                if (preg_match('#^\s*([^:<]{1,30}):\s*(.+)$#su', $line, $match)) {
                    $rows[] = ['label' => trim($match[1]), 'value' => trim($match[2])];
                } elseif (str_contains($line, 'mailto:')) {
                    $rows[] = ['label' => 'E-mail', 'value' => trim($line)];
                }
            }
            $blocks[] = ['title' => $block['title'], 'rows' => $rows];
        }

        $person = trim((string) $context->getData('contactName'));
        if (str_starts_with($person, 'Редакция')) {
            $person = '';
        }
        $contactEmail = strtolower(trim((string) $context->getData('contactEmail')));
        $supportEmail = strtolower(trim((string) $context->getData('supportEmail')));

        return [
            'blocks' => $blocks,
            'person' => $person,
            'supportSame' => $supportEmail === '' || $supportEmail === $contactEmail,
        ];
    }

    /**
     * Метатеги Open Graph и Twitter.
     */
    public function addSocialTags(string $hookName, array $args): int
    {
        $template = $args[1] ?? '';
        // Страницы модуля Static Pages рисуются своим шаблоном, но для
        // посетителя это такие же страницы журнала.
        if (!str_starts_with($template, 'frontend/')
                && !str_contains($template, 'staticPages')) {
            return Hook::CONTINUE;
        }

        /** @var \APP\template\TemplateManager $smarty */
        $smarty = $args[0];
        $request = Application::get()->getRequest();
        $context = $request->getContext();
        $site = $request->getSite();

        $isArticle = $template === 'frontend/pages/article.tpl';
        $title = $smarty->getTemplateVars('pageTitleTranslated')
            ?: ($context?->getLocalizedName() ?: $site->getLocalizedData('title'));
        $description = null;

        if ($isArticle) {
            $article = $smarty->getTemplateVars('article');
            if ($article) {
                $publication = $article->getCurrentPublication();
                $title = $publication->getLocalizedFullTitle() ?: $title;
                $description = $publication->getLocalizedData('abstract');
            }
        } elseif ($template === 'frontend/pages/issue.tpl') {
            $issue = $smarty->getTemplateVars('issue');
            if ($issue instanceof \APP\issue\Issue) {
                $description = $issue->getLocalizedDescription();
            }
        } elseif ($template === 'frontend/pages/indexJournal.tpl') {
            $description = $context?->getLocalizedData('description');
        } elseif ($template === 'frontend/pages/indexSite.tpl') {
            $description = $site->getLocalizedData('about');
        } elseif (str_contains($template, 'staticPages')) {
            // У страниц модуля заголовок лежит в собственной переменной.
            $title = $smarty->getTemplateVars('title') ?: $title;
            $description = $smarty->getTemplateVars('content');
        }

        $siteName = $context?->getLocalizedName() ?: $site->getLocalizedData('title');
        $locales = ['ru' => 'ru_RU', 'kk' => 'kk_KZ', 'en' => 'en_US'];
        $locale = $locales[Locale::getLocale()] ?? 'ru_RU';

        $tags = [
            'og:type' => $isArticle ? 'article' : 'website',
            'og:title' => $this->plainText($title, 120),
            'og:site_name' => $this->plainText($siteName, 120),
            'og:url' => $request->getCompleteUrl(),
            'og:locale' => $locale,
            'og:image' => $request->getBaseUrl() . '/plugins/themes/vestnik/assets/apple-touch-icon.png',
        ];
        if ($description) {
            $tags['og:description'] = $this->plainText($description, 200);
        }

        foreach ($tags as $property => $value) {
            if ($value === '') {
                continue;
            }
            $smarty->addHeader(
                'vestnik-' . str_replace(':', '-', $property),
                '<meta property="' . $property . '" content="' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '">'
            );
        }

        // Карточка без картинки на весь экран: логотип квадратный.
        $smarty->addHeader('vestnik-twitter-card', '<meta name="twitter:card" content="summary">');

        return Hook::CONTINUE;
    }

    /** Текст без разметки и переносов, обрезанный по длине. */
    protected function plainText(?string $value, int $limit): string
    {
        // Пробел вместо тега: иначе заголовок склеивается со следующим абзацем.
        $text = (string) preg_replace('/<[^>]+>/u', ' ', (string) $value);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        return mb_substr($text, 0, $limit, 'UTF-8');
    }

    /** Reuse editorial descriptions in OJS on public index and issue pages. */
    public function addPublicDescription(string $hookName, array $args): int
    {
        $template = $args[1] ?? '';
        $request = Application::get()->getRequest();
        $source = match ($template) {
            'frontend/pages/indexSite.tpl' => $request->getSite()?->getLocalizedData('about'),
            'frontend/pages/indexJournal.tpl' => $request->getContext()?->getLocalizedData('description'),
            default => null,
        };
        if ($template === 'frontend/pages/issue.tpl') {
            $issue = $args[0]->getTemplateVars('issue');
            if ($issue instanceof \APP\issue\Issue) {
                $source = $issue->getLocalizedDescription()
                    ?: $issue->getIssueIdentification() . ' - ' . $request->getContext()->getLocalizedName();
            }
        }
        if (!$source) {
            return Hook::CONTINUE;
        }

        $description = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($source), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        if ($description === '') {
            return Hook::CONTINUE;
        }
        $description = mb_substr($description, 0, 180, 'UTF-8');
        $args[0]->addHeader('vestnik-description', '<meta name="description" content="' . htmlspecialchars($description, ENT_QUOTES, 'UTF-8') . '">');
        return Hook::CONTINUE;
    }

    /** Include public content in every supported language and omit sign-in pages. */
    public function addJournalSitemapPages(string $hookName, array $args): int
    {
        $request = Application::get()->getRequest();
        $context = $request->getContext();
        if (!$context || !in_array($context->getPath(), ['tfm', 'nat', 'pp', 'sh', 'el'], true)) {
            return Hook::CONTINUE;
        }

        /** @var \DOMDocument $doc */
        $doc = $args[0];
        $root = $doc->documentElement;
        $base = rtrim($request->getBaseUrl(), '/') . '/' . rawurlencode($context->getPath());
        $suffixes = [''];

        // The OJS sitemap supplies issues and articles; retain their paths.
        foreach (iterator_to_array($root->childNodes) as $node) {
            if (!$node instanceof \DOMElement || $node->localName !== 'url') {
                continue;
            }
            $loc = $node->getElementsByTagName('loc')->item(0)?->textContent ?? '';
            $path = parse_url($loc, PHP_URL_PATH) ?: '';
            if (preg_match('~/' . preg_quote($context->getPath(), '~') . '/[^/]+(?:/(.*))?$~', $path, $match)) {
                $suffix = $match[1] ?? '';
                if (!in_array($suffix, ['login', 'user/register'], true)) {
                    $suffixes[] = $suffix;
                }
            }
            $root->removeChild($node);
        }

        // Static Pages stores its own paths, which the core sitemap omits.
        $staticPagesDao = DAORegistry::getDAO('StaticPagesDAO');
        if ($staticPagesDao) {
            $pages = $staticPagesDao->getByContextId($context->getId());
            while ($page = $pages->next()) {
                $suffixes[] = $page->getPath();
            }
        }
        array_push($suffixes, 'about/privacy', 'about/editorialMasthead', 'information/readers', 'information/librarians');
        $suffixes = array_unique($suffixes);

        foreach ($context->getSupportedLocales() as $locale) {
            foreach ($suffixes as $suffix) {
                $url = $base . '/' . rawurlencode($locale) . ($suffix === '' ? '' : '/' . $suffix);
                $entry = $doc->createElement('url');
                $loc = $doc->createElement('loc');
                $loc->appendChild($doc->createTextNode($url));
                $entry->appendChild($loc);
                $root->appendChild($entry);
            }
        }

        return Hook::CONTINUE;
    }

    /**
     * Общий значок вкладки с сайта ВКУ. Загруженный редакцией favicon журнала
     * имеет приоритет: OJS добавляет его самостоятельно.
     */
    public function addBrandIcons(string $hookName, array $args): int
    {
        // Страницы политик выводит модуль Static Pages своим шаблоном
        // («...staticPages:content.tpl»): без него в их шапке не было названия.
        $template = (string) ($args[1] ?? '');
        if (!str_starts_with($template, 'frontend/') && !str_contains($template, 'staticPages')) {
            return Hook::CONTINUE;
        }

        $request = Application::get()->getRequest();
        $context = $request->getContext();

        // Переключатель языков в шапке работает и на витрине, где журнала нет.
        if (!$context) {
            $args[0]->assign('vestnikSiteLocales', $request->getSite()->getSupportedLocales());

            // Подвал портала: список серий, чтобы в нём было куда перейти.
            $footerJournals = [];
            $journals = DAORegistry::getDAO('JournalDAO')->getAll(true);
            while ($journal = $journals->next()) {
                $title = $this->splitTitle((string) $journal->getLocalizedName());
                $name = $title['series'] ?: $title['brand'];
                // «Серия «...»» пять раз подряд читается тяжело: оставляем суть.
                if (preg_match('/«(.+)»/u', $name, $match)) {
                    $name = $match[1];
                }
                $footerJournals[] = ['path' => $journal->getPath(), 'name' => $name];
            }
            $args[0]->assign('vestnikFooterJournals', $footerJournals);
            $args[0]->assign('vestnikPublisherBlock', $this->publisherBlock());
            if ($template === 'frontend/pages/indexSite.tpl') {
                $args[0]->assign($this->portalData());
            }
        }

        // Название в шапке: журнал крупно, серия строкой ниже. Название
        // портала не делим: точка в нём только в инициале «С.».
        $args[0]->assign('vestnikTitle', $context
            ? $this->splitTitle((string) $context->getLocalizedName())
            : ['brand' => (string) $request->getSite()->getLocalizedTitle(), 'series' => '']);

        // Вид внутренней страницы: карточка на светлом фоне и, где у страницы
        // нет своей боковой колонки, общая колонка с разделами журнала.
        $pageKind = $this->pageKind($request, $context);
        $args[0]->assign('vestnikPageKind', $pageKind);
        // Страницы модуля Static Pages с карточкой темы над текстом:
        // «Выходные данные» (vestnikImprint.tpl, ей нужны данные журнала),
        // «Открытый доступ» и «Редакционная политика».
        if ($context && str_contains($template, 'staticPages')) {
            $staticPath = $request->getRequestedPage();
            if ($staticPath === 'publication-details') {
                $args[0]->assign('vestnikImprint', $this->imprintData($context));
            }
            $cards = [
                'open-access' => 'vestnikOpenAccess.tpl',
                'editorial-policy' => 'vestnikEditorialPolicy.tpl',
            ];
            $args[0]->assign('vestnikStaticCard', $cards[$staticPath] ?? '');
        }
        if ($context && $template === 'frontend/pages/contact.tpl') {
            $args[0]->assign('vestnikContact', $this->contactData($context));
        }
        if ($pageKind === 'aside') {
            $args[0]->assign('vestnikMostRead', $this->mostReadArticles($context->getId(), 5));
        }

        if ($context && $context->getLocalizedFavicon()) {
            return Hook::CONTINUE;
        }

        $assetUrl = htmlspecialchars($request->getBaseUrl() . '/plugins/themes/vestnik/assets/', ENT_QUOTES, 'UTF-8');
        $templateManager = $args[0];
        $templateManager->addHeader('vestnik-favicon-32', '<link rel="icon" type="image/png" sizes="32x32" href="' . $assetUrl . 'favicon-32.png">');
        $templateManager->addHeader('vestnik-favicon-192', '<link rel="icon" type="image/png" sizes="192x192" href="' . $assetUrl . 'favicon-192.png">');
        $templateManager->addHeader('vestnik-apple-icon', '<link rel="apple-touch-icon" sizes="180x180" href="' . $assetUrl . 'apple-touch-icon.png">');

        return Hook::CONTINUE;
    }

    /**
     * Вид страницы для шаблонов и стилей.
     */
    protected function pageKind(PKPRequest $request, ?\PKP\context\Context $context): string
    {
        if (!$context || !($request->getRouter() instanceof PKPPageRouter)) {
            return 'plain';
        }
        $page = (string) $request->getRequestedPage();
        $op = (string) $request->getRequestedOp();
        if (in_array($page, ['', 'index', 'login', 'user', 'submission', 'submissions', 'dashboard', 'reviewer', 'reviewerapply',
            'authorDashboard', 'workflow', 'management', 'stats', 'payment', 'notification'], true)) {
            return 'plain';
        }
        if ($page === 'article' || ($page === 'about' && in_array($op, ['', 'index'], true))) {
            return 'card';
        }
        if (in_array($page, ['announcement', 'issue', 'search', 'information'], true)
            || ($page === 'about' && in_array($op, ['contact', 'editorialMasthead', 'submissions'], true))
            || DB::table('static_pages')->where('context_id', $context->getId())->where('path', $page)->exists()) {
            return 'aside';
        }
        return 'card';
    }

    /**
     * Название серии на две части для шапки: журнал и серия.
     *
     * @return array{brand: string, series: string}
     */
    protected function splitTitle(string $name): array
    {
        $position = strrpos($name, '. ');
        if ($position === false || $position < 12) {
            return ['brand' => $name, 'series' => ''];
        }
        return [
            'brand' => trim(substr($name, 0, $position)),
            'series' => trim(substr($name, $position + 2)),
        ];
    }

    /**
     * Данные для нашего шаблона главной страницы журнала.
     */
    public function addJournalIndexData(string $hookName, array $args): int
    {
        // Страница «О журнале» показывает те же описание, тематику и паспорт,
        // что главная серии (общий блок journalProfile.tpl), поэтому получает
        // часть тех же данных.
        $isAbout = ($args[1] ?? null) === 'frontend/pages/about.tpl';
        if (($args[1] ?? null) !== 'frontend/pages/indexJournal.tpl' && !$isAbout) {
            return Hook::CONTINUE;
        }

        $request = Application::get()->getRequest();
        if (!($request->getRouter() instanceof PKPPageRouter)) {
            return Hook::CONTINUE;
        }

        $context = $request->getContext();
        if (!$context) {
            return Hook::CONTINUE;
        }

        /** @var \APP\template\TemplateManager $templateManager */
        $templateManager = $args[0];
        $profileDescription = (string) $context->getLocalizedData('description');
        if (preg_match('/^\s*<p[^>]*>(.*?)<\/p>/su', $profileDescription, $firstParagraph)
            && trim(html_entity_decode(strip_tags($firstParagraph[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8')) === trim($context->getLocalizedName())) {
            $profileDescription = substr($profileDescription, strlen($firstParagraph[0]));
        }
        // The seeded one-line text merely says that topics are listed below.
        if (in_array(trim(strip_tags($profileDescription)), [
            'Публикует научные статьи по направлениям, перечисленным в разделах журнала.',
            'Журнал бөлімдерінде көрсетілген бағыттар бойынша ғылыми мақалаларды жариялайды.',
            'Publishes research articles in the fields listed in the journal sections.',
        ], true)) {
            $profileDescription = '';
        }
        // Разделы, скрытые от авторов, в тематику не попадают.
        $sections = Repo::section()->getCollector()
            ->filterByContextIds([$context->getId()])
            ->excludeInactive()
            ->excludeEditorOnly()
            ->getMany();
        if ($isAbout) {
            $templateManager->assign([
                'vestnikProfileDescription' => $profileDescription,
                'vestnikSections' => $sections,
                'vestnikSchedule' => $this->issueSchedule(),
                'vestnikDeadline' => $this->nextDeadline(),
            ]);
            return Hook::CONTINUE;
        }
        $templateManager->assign([
            'vestnikProfileDescription' => $profileDescription,
            'vestnikSections' => $sections,
            'vestnikRecentIssues' => Repo::issue()->getCollector()
                ->filterByContextIds([$context->getId()])
                ->filterByPublished(true)
                ->orderBy(Repo::issue()->getCollector()::ORDERBY_PUBLISHED_ISSUES)
                ->limit(5)
                ->getMany(),
            // Число статей текущего выпуска для баннера на главной.
            'vestnikIssueArticles' => ($issue = $templateManager->getTemplateVars('issue'))
                ? Repo::submission()->getCollector()
                    ->filterByContextIds([$context->getId()])
                    ->filterByIssueIds([$issue->getId()])
                    ->filterByStatus([PKPSubmission::STATUS_PUBLISHED])
                    ->getCount()
                : 0,
            'vestnikStats' => $this->journalStats($context->getId()) + $this->journalTimings($context->getId()),
            'vestnikCharts' => $this->journalChartsHtml($context->getId()),
            // Ближайший срок подачи и график выпусков из ТЗ.
            'vestnikDeadline' => $this->nextDeadline(),
            'vestnikSchedule' => $this->issueSchedule(),
            'vestnikIssueTiles' => $this->issueTiles($context->getId()),
            'vestnikIssueDates' => $this->issueDates($context->getId()),
            'vestnikFacts' => $this->journalFacts($context),
            'vestnikMostRead' => $this->mostReadArticles($context->getId(), 5),
            // Контакты редакции из настроек журнала: редакция правит их сама.
            'vestnikContact' => [
                'name' => (string) $context->getData('contactName'),
                'email' => (string) $context->getData('contactEmail'),
                'address' => (string) $context->getData('mailingAddress'),
            ],
        ]);

        return Hook::CONTINUE;
    }

    /**
     * График выпусков и сроки подачи из ТЗ (страница «О журнале» общего
     * журнала): № 1 выходит до 30 марта, статьи в него - до 15 февраля, и так
     * по кварталам.
     */
    protected const ISSUE_SCHEDULE = [
        1 => ['deadline' => '02-15', 'out' => '03-30'],
        2 => ['deadline' => '05-15', 'out' => '06-30'],
        3 => ['deadline' => '08-15', 'out' => '09-30'],
        4 => ['deadline' => '11-15', 'out' => '12-30'],
    ];

    /**
     * Ближайший срок подачи: в какой номер и до какого числа принимают статьи.
     *
     * @return array{number: int, year: int, deadline: string, out: string}
     */
    protected function nextDeadline(?\DateTimeImmutable $today = null): array
    {
        $today ??= new \DateTimeImmutable('today');
        $year = (int) $today->format('Y');
        foreach ([$year, $year + 1] as $y) {
            foreach (self::ISSUE_SCHEDULE as $number => $dates) {
                $deadline = new \DateTimeImmutable($y . '-' . $dates['deadline']);
                if ($deadline >= $today) {
                    return [
                        'number' => $number,
                        'year' => $y,
                        'deadline' => $this->dayMonth($deadline, true),
                        'out' => $this->dayMonth(new \DateTimeImmutable($y . '-' . $dates['out']), true),
                    ];
                }
            }
        }
        return [];
    }

    /** График для паспорта: номер, срок подачи, выход - без года. */
    protected function issueSchedule(): array
    {
        $rows = [];
        foreach (self::ISSUE_SCHEDULE as $number => $dates) {
            $rows[] = [
                'number' => $number,
                'deadline' => $this->dayMonth(new \DateTimeImmutable('2000-' . $dates['deadline']), false),
                'out' => $this->dayMonth(new \DateTimeImmutable('2000-' . $dates['out']), false),
            ];
        }
        return $rows;
    }

    /**
     * Три последних действующих объявления журнала, кроме открытого, - для
     * блока «Другие объявления» на странице объявления.
     */
    public function addOtherAnnouncements(string $hookName, array $args): int
    {
        if (($args[1] ?? null) !== 'frontend/pages/announcement.tpl') {
            return Hook::CONTINUE;
        }
        $templateManager = $args[0];
        $context = Application::get()->getRequest()->getContext();
        $current = $templateManager->getTemplateVars('announcement');
        if (!$context || !$current) {
            return Hook::CONTINUE;
        }
        $others = \PKP\announcement\Announcement::withActiveByDate()
            ->withContextIds([$context->getId()])
            ->where('announcement_id', '!=', $current->id)
            ->orderBy(\PKP\announcement\Announcement::CREATED_AT, 'desc')
            ->limit(3)
            ->get();
        $templateManager->assign('vestnikOtherAnnouncements', $others->all());
        return Hook::CONTINUE;
    }

    /**
     * Модификатор шаблонов vestnik_date: дата объявления (и любая другая)
     * словами на языке страницы, как в сроках приёма и на странице статьи.
     */
    public function registerDateModifier(string $hookName, array $args): int
    {
        $templateManager = $args[0];
        if (empty($templateManager->registered_plugins['modifier']['vestnik_date'])) {
            $templateManager->registerPlugin('modifier', 'vestnik_date', function ($date): string {
                if (!$date instanceof \DateTimeInterface) {
                    $date = new \DateTimeImmutable((string) $date);
                }
                return $this->dayMonth(\DateTimeImmutable::createFromInterface($date), true);
            });
        }
        return Hook::CONTINUE;
    }

    /**
     * «15 февраля 2027», «2027 жылғы 15 ақпан», «15 February 2027»; без года -
     * «15 февраля». Своими списками: у intl в контейнере нет казахского.
     */
    protected function dayMonth(\DateTimeImmutable $date, bool $withYear): string
    {
        $months = [
            'ru' => ['января', 'февраля', 'марта', 'апреля', 'мая', 'июня', 'июля', 'августа', 'сентября', 'октября', 'ноября', 'декабря'],
            'kk' => ['қаңтар', 'ақпан', 'наурыз', 'сәуір', 'мамыр', 'маусым', 'шілде', 'тамыз', 'қыркүйек', 'қазан', 'қараша', 'желтоқсан'],
            'en' => ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
        ];
        $language = substr(Locale::getLocale(), 0, 2);
        $month = ($months[$language] ?? $months['en'])[(int) $date->format('n') - 1];
        $day = (int) $date->format('j');
        if (!$withYear) {
            return $day . ' ' . $month;
        }
        $year = $date->format('Y');
        return $language === 'kk' ? $year . ' жылғы ' . $day . ' ' . $month : $day . ' ' . $month . ' ' . $year;
    }

    /**
     * Даты опубликованных выпусков серии словами: id выпуска => «20 ноября 2026».
     *
     * @return array<int, string>
     */
    protected function issueDates(int $contextId): array
    {
        $dates = [];
        $rows = DB::table('issues')
            ->where('journal_id', $contextId)
            ->where('published', 1)
            ->whereNotNull('date_published')
            ->pluck('date_published', 'issue_id');
        foreach ($rows as $issueId => $date) {
            $dates[(int) $issueId] = $this->dayMonth(new \DateTimeImmutable((string) $date), true);
        }
        return $dates;
    }

    /**
     * Плитки прошлых выпусков: число статей и PDF всего выпуска.
     *
     * @return array<int, array{articles: int, galleyId: string|int|null, galleyLabel: string}>
     */
    protected function issueTiles(int $contextId): array
    {
        $counts = DB::table('publications as p')
            ->join('submissions as s', 's.current_publication_id', '=', 'p.publication_id')
            ->where('s.context_id', $contextId)
            ->where('s.status', PKPSubmission::STATUS_PUBLISHED)
            ->whereNotNull('p.issue_id')
            ->groupBy('p.issue_id')
            ->selectRaw('p.issue_id, count(*) as total')
            ->pluck('total', 'issue_id');
        $galleyDao = DAORegistry::getDAO('IssueGalleyDAO'); /** @var \APP\issue\IssueGalleyDAO $galleyDao */
        $tiles = [];
        foreach ($counts as $issueId => $total) {
            $galley = array_values($galleyDao->getByIssueId((int) $issueId))[0] ?? null;
            $tiles[(int) $issueId] = [
                'articles' => (int) $total,
                'galleyId' => $galley?->getBestGalleyId(),
                'galleyLabel' => $galley ? $galley->getGalleyLabel() : '',
            ];
        }
        return $tiles;
    }

    /**
     * Соседние выпуски для ссылок «предыдущий / следующий» под содержанием:
     * опубликованные выпуски серии по году, тому и номеру.
     *
     * @return array{prev: ?array{url: string, label: string}, next: ?array{url: string, label: string}}
     */
    protected function issueNeighbours(\APP\issue\Issue $issue): array
    {
        $issues = array_values(Repo::issue()->getCollector()
            ->filterByContextIds([$issue->getJournalId()])
            ->filterByPublished(true)
            ->getMany()
            ->sort(fn ($a, $b) => [(int) $a->getYear(), (int) $a->getVolume(), (int) $a->getNumber(), $a->getId()]
                <=> [(int) $b->getYear(), (int) $b->getVolume(), (int) $b->getNumber(), $b->getId()])
            ->all());
        $request = Application::get()->getRequest();
        $link = fn (?\APP\issue\Issue $other) => $other ? [
            'url' => $request->getDispatcher()->url($request, Application::ROUTE_PAGE, null, 'issue', 'view', [$other->getBestIssueId()]),
            'label' => $other->getIssueIdentification(['showTitle' => false]),
        ] : null;
        $ids = array_map(fn ($item) => $item->getId(), $issues);
        $index = array_search($issue->getId(), $ids, true);
        if ($index === false) {
            return ['prev' => null, 'next' => null];
        }
        return [
            'prev' => $link($issues[$index - 1] ?? null),
            'next' => $link($issues[$index + 1] ?? null),
        ];
    }

    /**
     * Сроки рассмотрения, медиана в днях: от подачи до первого решения редакции
     * (принять, доработать, отклонить) и от подачи до публикации.
     *
     * @return array{daysToDecision: ?int, daysToPublication: ?int}
     */
    protected function journalTimings(int $contextId): array
    {
        $decisions = DB::table('submissions as s')
            ->join('edit_decisions as d', 'd.submission_id', '=', 's.submission_id')
            ->where('s.context_id', $contextId)
            ->whereNotNull('s.date_submitted')
            ->whereIn('d.decision', [Decision::ACCEPT, Decision::PENDING_REVISIONS, Decision::RESUBMIT, Decision::DECLINE, Decision::INITIAL_DECLINE])
            ->groupBy('s.submission_id', 's.date_submitted')
            ->selectRaw('s.date_submitted as submitted, min(d.date_decided) as done')
            ->get();
        $published = DB::table('submissions as s')
            ->join('publications as p', 'p.publication_id', '=', 's.current_publication_id')
            ->where('s.context_id', $contextId)
            ->where('s.status', PKPSubmission::STATUS_PUBLISHED)
            ->whereNotNull('s.date_submitted')
            ->whereNotNull('p.date_published')
            ->selectRaw('s.date_submitted as submitted, p.date_published as done')
            ->get();

        $median = function ($rows): ?int {
            $days = [];
            foreach ($rows as $row) {
                $value = (int) floor((strtotime((string) $row->done) - strtotime((string) $row->submitted)) / 86400);
                if ($value >= 0) {
                    $days[] = $value;
                }
            }
            if (count($days) < 3) {
                return null;
            }
            sort($days);
            $middle = intdiv(count($days), 2);
            $value = count($days) % 2 ? $days[$middle] : (int) round(($days[$middle - 1] + $days[$middle]) / 2);
            return $value >= 1 ? $value : null;
        };

        return [
            'daysToDecision' => $median($decisions),
            'daysToPublication' => $median($published),
        ];
    }

    /**
     * Факты для первого экрана, как у Жетысу (главный редактор, издатель).
     *
     * @return array{publisher: string, editors: array<int, array{role: string, names: string}>}
     */
    protected function journalFacts(\PKP\context\Context $context): array
    {
        $rows = DB::table('user_user_groups as uug')
            ->join('user_groups as g', 'g.user_group_id', '=', 'uug.user_group_id')
            ->join('users as u', 'u.user_id', '=', 'uug.user_id')
            ->where('g.context_id', $context->getId())
            ->where('g.role_id', \PKP\security\Role::ROLE_ID_MANAGER)
            ->where('g.masthead', 1)
            ->where('uug.masthead', 1)
            ->where('u.disabled', 0)
            ->where(fn ($q) => $q->whereNull('uug.date_end')->orWhere('uug.date_end', '>', now()))
            ->orderBy('g.user_group_id')
            ->orderBy('uug.date_start')
            ->select('g.user_group_id', 'uug.user_id')
            ->get();
        $editors = [];
        foreach ($rows as $row) {
            $user = Repo::user()->get((int) $row->user_id);
            $group = Repo::userGroup()->get((int) $row->user_group_id);
            if ($user && $group) {
                $editors[(int) $row->user_group_id]['role'] = (string) $group->getLocalizedData('name');
                $editors[(int) $row->user_group_id]['names'][] = $user->getFullName();
            }
        }

        return [
            'publisher' => (string) $context->getData('publisherInstitution'),
            'editors' => array_map(fn ($editor) => ['role' => $editor['role'], 'names' => implode(', ', $editor['names'])], array_values($editors)),
        ];
    }

    /**
     * Поиск без слов и автора: только годы публикации и (на портале) серия.
     */
    public function searchByFiltersOnly(string $hookName, array $args): bool
    {
        $context = $args[0];
        $keywords = $args[1];
        $from = $args[2];
        $to = $args[3];
        $exclude = $args[6];
        $page = max(1, (int) $args[7]);
        $perPage = max(1, (int) $args[8]);

        foreach ((array) $keywords as $value) {
            if (trim((string) $value) !== '') {
                return Hook::CONTINUE;
            }
        }
        // Серия как фильтр - только на портале: в журнале контекст задан
        // всегда, и пустая страница поиска не должна выводить все статьи.
        $seriesChosen = $context && !Application::get()->getRequest()->getContext();
        if (!$from && !$to && !$seriesChosen) {
            return Hook::CONTINUE;
        }

        $query = DB::table('submissions as s')
            ->join('publications as p', 'p.publication_id', '=', 's.current_publication_id')
            ->join('journals as j', 'j.journal_id', '=', 's.context_id')
            ->where('j.enabled', 1)
            ->where('s.status', PKPSubmission::STATUS_PUBLISHED)
            ->where('p.status', PKPSubmission::STATUS_PUBLISHED)
            ->when($context, fn ($q) => $q->where('s.context_id', $context->getId()))
            ->when($from, fn ($q) => $q->where('p.date_published', '>=', $from))
            ->when($to, fn ($q) => $q->where('p.date_published', '<=', $to));

        // Порядок - тем же кодом ядра, что и у обычного поиска: по дате,
        // названию, популярности.
        $rows = $query
            ->leftJoin('issues as i', 'i.issue_id', '=', 'p.issue_id')
            ->orderBy('p.date_published')
            ->orderBy('s.submission_id')
            ->get(['s.submission_id', 's.context_id', 'p.date_published', 'i.date_published as issue_date']);
        $unordered = [];
        foreach ($rows as $row) {
            $unordered[(int) $row->submission_id] = [
                'count' => 1,
                'journal_id' => (int) $row->context_id,
                'publicationDate' => (string) $row->date_published,
                'issuePublicationDate' => (string) $row->issue_date,
            ];
        }
        [$orderBy, $orderDir] = $args[4] === 'score' ? ['publicationDate', 'desc'] : [$args[4], $args[5]];
        $ordered = (new \APP\search\ArticleSearch())->getSparseArray($unordered, $orderBy, $orderDir, (array) $exclude);

        $args[9] = count($ordered);
        $args[11] = array_slice($ordered, ($page - 1) * $perPage, $perPage);

        return Hook::ABORT;
    }

    /**
     * Сведения результата поиска одной строкой: язык, DOI, просмотры и
     * скачивания (part=facts), и ссылка «Цитировать» (part=cite).
     */
    public function addSearchResultFacts(string $hookName, array $args): bool
    {
        $params = $args[0];
        $output = &$args[2];
        $article = $params['article'] ?? null;
        $publication = $article?->getCurrentPublication();
        if (!$article || !$publication) {
            return false;
        }
        $e = fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');

        if (($params['part'] ?? 'facts') === 'cite') {
            $journal = $params['journal'] ?? null;
            $issue = $params['issue'] ?? null;
            if (!$journal || !$issue) {
                return false;
            }
            $settings = DB::table('plugin_settings')
                ->where('plugin_name', 'citationstylelanguageplugin')
                ->where('context_id', $journal->getId())
                ->pluck('setting_value', 'setting_name');
            if (empty($settings['enabled'])) {
                return false;
            }
            $request = Application::get()->getRequest();
            $url = $request->getDispatcher()->url(
                $request,
                Application::ROUTE_PAGE,
                $journal->getPath(),
                'citationstylelanguage',
                'get',
                [$settings['primaryCitationStyle'] ?? 'apa'],
                [
                    'submissionId' => $article->getId(),
                    'publicationId' => $publication->getId(),
                    'issueId' => $issue->getId(),
                    'return' => 'json',
                ]
            );
            $output .= '<button type="button" class="vestnik_result__cite" data-citation-url="' . $e($url) . '">'
                . $e(__('plugins.themes.vestnik.search.cite')) . '</button>';
            return false;
        }

        $parts = [];
        if ($article->getData('locale')) {
            $parts[] = '<span>' . $e($this->languageName((string) $article->getData('locale'))) . '</span>';
        }
        $doi = $publication->getData('doiObject');
        if ($doi && $doi->getResolvingUrl()) {
            $parts[] = '<span>DOI <a href="' . $e($doi->getResolvingUrl()) . '">' . $e($doi->getData('doi')) . '</a></span>';
        }
        $stats = $this->submissionStats($article->getId());
        if ($stats['views'] || $stats['downloads']) {
            $parts[] = '<span>' . $e(__('plugins.themes.vestnik.metrics.views')) . ': ' . (int) $stats['views'] . '</span>';
            $parts[] = '<span>' . $e(__('plugins.themes.vestnik.metrics.downloads')) . ': ' . (int) $stats['downloads'] . '</span>';
        }
        $output .= implode('', $parts);
        return false;
    }

    /**
     * Данные для архива и страницы выпуска.
     */
    public function addIssuePagesData(string $hookName, array $args): int
    {
        $template = $args[1] ?? null;
        // Поиск: годы для фильтра «с - по». В серии без опубликованных статей
        // ядро отдаёт пустые yearStart и yearEnd, и цикл в шаблоне падал с 500.
        if ($template === 'frontend/pages/search.tpl') {
            $templateManager = $args[0];
            $end = (int) $templateManager->getTemplateVars('yearEnd') ?: (int) date('Y');
            $start = (int) $templateManager->getTemplateVars('yearStart') ?: $end;
            $templateManager->assign([
                'vestnikYearStart' => min($start, $end),
                'vestnikYearEnd' => $end,
            ]);
            return Hook::CONTINUE;
        }
        if (!in_array($template, ['frontend/pages/issueArchive.tpl', 'frontend/pages/issue.tpl'], true)) {
            return Hook::CONTINUE;
        }
        /** @var \APP\template\TemplateManager $templateManager */
        $templateManager = $args[0];

        if ($template === 'frontend/pages/issue.tpl') {
            $issue = $templateManager->getTemplateVars('issue');
            if ($issue) {
                $published = $issue->getDatePublished();
                $templateManager->assign([
                    'vestnikIssueStats' => $this->issueStats([$issue->getId()])[$issue->getId()] ?? null,
                    // «20 ноября 2026» вместо «2026-11-20».
                    'vestnikIssueDate' => $published ? $this->dayMonth(new \DateTimeImmutable($published), true) : '',
                    'vestnikIssueNav' => $this->issueNeighbours($issue),
                ]);
            }
            return Hook::CONTINUE;
        }

        $issues = [];
        foreach ($templateManager->getTemplateVars('issues') ?? [] as $issue) {
            $issues[] = $issue;
        }
        usort($issues, fn ($a, $b) => [(int) $b->getYear(), (int) $b->getVolume(), (int) $b->getNumber(), (string) $b->getDatePublished()]
            <=> [(int) $a->getYear(), (int) $a->getVolume(), (int) $a->getNumber(), (string) $a->getDatePublished()]);
        $years = [];
        foreach ($issues as $issue) {
            $years[(string) ($issue->getYear() ?: '')][] = $issue;
        }
        $request = Application::get()->getRequest();
        $articlesView = $request->getUserVar('view') === 'articles';
        $contextId = $request->getContext()?->getId();
        // Даты выпусков словами, как на странице выпуска.
        $issueDates = [];
        foreach ($issues as $issue) {
            $issueDates[$issue->getId()] = $issue->getDatePublished()
                ? $this->dayMonth(new \DateTimeImmutable($issue->getDatePublished()), true)
                : '';
        }
        $templateManager->assign([
            'vestnikArchiveYears' => $years,
            // Плитки выпусков - те же, что на главной серии: число статей и PDF.
            'vestnikIssueTiles' => $contextId ? $this->issueTiles($contextId) : [],
            'vestnikIssueDates' => $issueDates,
            'vestnikArchiveView' => $articlesView ? 'articles' : 'issues',
            'vestnikArchiveArticles' => $articlesView && $contextId ? $this->archiveArticles($contextId) : [],
        ]);
        return Hook::CONTINUE;
    }

    /**
     * Вкладка «Статьи» в архиве: все опубликованные
     * статьи серии по годам, новые сверху.
     *
     * @return array<string, array<int, array>>
     */
    protected function archiveArticles(int $contextId): array
    {
        $collector = Repo::submission()->getCollector();
        $submissions = $collector
            ->filterByContextIds([$contextId])
            ->filterByStatus([PKPSubmission::STATUS_PUBLISHED])
            ->orderBy($collector::ORDERBY_DATE_PUBLISHED, $collector::ORDER_DIR_DESC)
            ->limit(500)
            ->getMany();
        $request = Application::get()->getRequest();
        $dispatcher = $request->getDispatcher();
        $issues = [];
        $sections = [];
        $years = [];
        foreach ($submissions as $submission) {
            $publication = $submission->getCurrentPublication();
            if (!$publication) {
                continue;
            }
            $issueId = (int) $publication->getData('issueId');
            if ($issueId && !array_key_exists($issueId, $issues)) {
                $issues[$issueId] = Repo::issue()->get($issueId);
            }
            $issue = $issueId ? $issues[$issueId] : null;
            $date = (string) $publication->getData('datePublished');
            $sectionId = (int) $publication->getData('sectionId');
            if ($sectionId && !array_key_exists($sectionId, $sections)) {
                $sections[$sectionId] = Repo::section()->get($sectionId);
            }
            // Имена на языке интерфейса, как в поиске и содержании выпуска.
            $authors = [];
            foreach ($publication->getData('authors') ?? [] as $author) {
                $authors[] = $author->getFullName();
            }
            $years[substr($date, 0, 4) ?: ''][] = [
                'title' => html_entity_decode(strip_tags((string) $publication->getLocalizedFullTitle(null, 'html')), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                'url' => $dispatcher->url($request, Application::ROUTE_PAGE, null, 'article', 'view', [$submission->getBestId()]),
                'authors' => implode(', ', $authors),
                'issue' => $issue ? (string) $issue->getIssueIdentification() : '',
                'issueUrl' => $issue ? $dispatcher->url($request, Application::ROUTE_PAGE, null, 'issue', 'view', [$issue->getBestIssueId()]) : '',
                'section' => $sectionId && $sections[$sectionId] ? (string) $sections[$sectionId]->getLocalizedTitle() : '',
                'date' => $date,
                'dateText' => $date ? $this->dayMonth(new \DateTimeImmutable($date), true) : '',
                'pages' => (string) $publication->getData('pages'),
                'article' => $submission,
                'publication' => $publication,
                'issueObject' => $issue,
            ];
        }
        krsort($years);
        return $years;
    }

    /**
     * Статьи, просмотры и скачивания по выпускам.
     *
     * @param int[] $issueIds
     * @return array<int, array{articles: int, views: int, downloads: int}>
     */
    protected function issueStats(array $issueIds): array
    {
        if (!$issueIds) {
            return [];
        }
        $stats = array_fill_keys($issueIds, ['articles' => 0, 'views' => 0, 'downloads' => 0]);
        $articles = DB::table('publications as p')
            ->join('submissions as s', 's.current_publication_id', '=', 'p.publication_id')
            ->whereIn('p.issue_id', $issueIds)
            ->where('s.status', PKPSubmission::STATUS_PUBLISHED)
            ->groupBy('p.issue_id')
            ->selectRaw('p.issue_id, count(*) as total')
            ->pluck('total', 'issue_id');
        foreach ($articles as $issueId => $total) {
            $stats[(int) $issueId]['articles'] = (int) $total;
        }
        $metrics = DB::table('metrics_submission as m')
            ->join('submissions as s', 's.submission_id', '=', 'm.submission_id')
            ->join('publications as p', 'p.publication_id', '=', 's.current_publication_id')
            ->whereIn('p.issue_id', $issueIds)
            ->where('s.status', PKPSubmission::STATUS_PUBLISHED)
            ->groupBy('p.issue_id', 'm.assoc_type')
            ->selectRaw('p.issue_id, m.assoc_type, sum(m.metric) as total')
            ->get();
        foreach ($metrics as $row) {
            $key = (int) $row->assoc_type === Application::ASSOC_TYPE_SUBMISSION ? 'views'
                : ((int) $row->assoc_type === Application::ASSOC_TYPE_SUBMISSION_FILE ? 'downloads' : null);
            if ($key) {
                $stats[(int) $row->issue_id][$key] += (int) $row->total;
            }
        }
        return $stats;
    }

    /**
     * Самые читаемые статьи серии для боковой колонки главной.
     *
     * @return array<int, array{id: int, title: string, views: int}>
     */
    protected function mostReadArticles(int $contextId, int $limit): array
    {
        $rows = DB::table('metrics_submission as m')
            ->join('submissions as s', 's.submission_id', '=', 'm.submission_id')
            ->where('m.context_id', $contextId)
            ->where('m.assoc_type', Application::ASSOC_TYPE_SUBMISSION)
            ->where('s.status', PKPSubmission::STATUS_PUBLISHED)
            ->groupBy('m.submission_id')
            ->orderByRaw('sum(m.metric) desc')
            ->limit($limit)
            ->selectRaw('m.submission_id, sum(m.metric) as views')
            ->get();

        $articles = [];
        foreach ($rows as $row) {
            $publication = Repo::submission()->get((int) $row->submission_id)?->getCurrentPublication();
            if ($publication) {
                $articles[] = [
                    'id' => (int) $row->submission_id,
                    'title' => (string) $publication->getLocalizedFullTitle(),
                    'views' => (int) $row->views,
                ];
            }
        }
        return $articles;
    }

    /**
     * Журнал в цифрах для главной страницы.
     */
    protected function journalStats(int $contextId): array
    {
        $articles = DB::table('submissions')
            ->where('context_id', $contextId)
            ->where('status', PKPSubmission::STATUS_PUBLISHED)
            ->count();

        $issues = DB::table('issues')
            ->where('journal_id', $contextId)
            ->where('published', 1)
            ->count();

        $authors = DB::table('authors as a')
            ->join('publications as p', 'p.publication_id', '=', 'a.publication_id')
            ->join('submissions as s', 's.current_publication_id', '=', 'p.publication_id')
            ->where('s.context_id', $contextId)
            ->where('s.status', PKPSubmission::STATUS_PUBLISHED)
            ->distinct()
            ->count('a.email');

        $metrics = DB::table('metrics_submission')
            ->where('context_id', $contextId)
            ->selectRaw('assoc_type, sum(metric) as total')
            ->groupBy('assoc_type')
            ->pluck('total', 'assoc_type');

        return [
            'articles' => $articles,
            'issues' => $issues,
            'authors' => $authors,
            'views' => (int) ($metrics[Application::ASSOC_TYPE_SUBMISSION] ?? 0),
            'downloads' => (int) ($metrics[Application::ASSOC_TYPE_SUBMISSION_FILE] ?? 0),
        ];
    }

    /**
     * Последние $count месяцев по возрастанию, ключи «ГГГГ-ММ».
     *
     * @return string[]
     */
    protected function lastMonths(int $count = 12): array
    {
        $months = [];
        $first = new \DateTimeImmutable('first day of this month');
        for ($i = $count - 1; $i >= 0; $i--) {
            $months[] = $first->modify("-{$i} month")->format('Y-m');
        }
        return $months;
    }

    /**
     * Название месяца на языке интерфейса: короткое для оси, полное для
     * подсказки и таблицы.
     */
    protected function monthName(string $month, bool $full): string
    {
        $names = [
            'ru' => [['янв', 'фев', 'мар', 'апр', 'май', 'июн', 'июл', 'авг', 'сен', 'окт', 'ноя', 'дек'],
                ['Январь', 'Февраль', 'Март', 'Апрель', 'Май', 'Июнь', 'Июль', 'Август', 'Сентябрь', 'Октябрь', 'Ноябрь', 'Декабрь']],
            'kk' => [['қаң', 'ақп', 'нау', 'сәу', 'мам', 'мау', 'шіл', 'там', 'қыр', 'қаз', 'қар', 'жел'],
                ['Қаңтар', 'Ақпан', 'Наурыз', 'Сәуір', 'Мамыр', 'Маусым', 'Шілде', 'Тамыз', 'Қыркүйек', 'Қазан', 'Қараша', 'Желтоқсан']],
            'en' => [['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
                ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December']],
        ];
        $language = substr(Locale::getLocale(), 0, 2);
        $list = $names[$language] ?? $names['en'];
        [$year, $index] = [substr($month, 0, 4), (int) substr($month, 5, 2) - 1];
        return $full ? $list[1][$index] . ' ' . $year : $list[0][$index];
    }

    /**
     * Ряд по месяцам: ['ГГГГ-ММ' => число] превращаем в точки графика.
     *
     * @param array<string, int> $values
     * @param string[] $months ключи «ГГГГ-ММ» по возрастанию
     * @return array<int, array{month: string, short: string, full: string, value: int}>
     */
    protected function monthSeries(array $values, array $months): array
    {
        return array_map(fn (string $month) => [
            'month' => $month,
            'short' => $this->monthName($month, false),
            'full' => $this->monthName($month, true),
            'value' => (int) ($values[$month] ?? 0),
        ], $months);
    }

    /**
     * Месяцы календарного года; у текущего года - только прошедшие и
     * текущий, будущих нулей на графике нет.
     *
     * @return string[]
     */
    protected function yearMonths(int $year): array
    {
        $last = $year === (int) date('Y') ? (int) date('n') : 12;
        return array_map(fn (int $m) => sprintf('%d-%02d', $year, $m), range(1, $last));
    }

    /**
     * Ряды по годам: последние три календарных года, только годы с данными.
     *
     * @param array<string, int> $values по месяцам «ГГГГ-ММ»
     * @return array<int, array> год => ряд
     */
    protected function yearSeries(array $values): array
    {
        $years = [];
        $current = (int) date('Y');
        for ($year = $current - 2; $year <= $current; $year++) {
            $series = $this->monthSeries($values, $this->yearMonths($year));
            if (array_sum(array_column($series, 'value'))) {
                $years[$year] = $series;
            }
        }
        return $years;
    }

    /**
     * Графики «Журнал в цифрах»: просмотры и поступившие рукописи по месяцам за
     * последние три года (переключение по годам), языки опубликованных статей и
     * итоги рассмотрения.
     */
    protected function journalCharts(int $contextId): array
    {
        $from = ((int) date('Y') - 2) . '-01-01';

        $views = DB::table('metrics_submission')
            ->where('context_id', $contextId)
            ->where('assoc_type', Application::ASSOC_TYPE_SUBMISSION)
            ->where('date', '>=', $from)
            ->groupByRaw('substr(date, 1, 7)')
            ->selectRaw('substr(date, 1, 7) as month, sum(metric) as total')
            ->pluck('total', 'month')
            ->all();

        $submitted = DB::table('submissions')
            ->where('context_id', $contextId)
            ->whereNotNull('date_submitted')
            ->where('date_submitted', '>=', $from)
            ->groupByRaw('substr(date_submitted, 1, 7)')
            ->selectRaw('substr(date_submitted, 1, 7) as month, count(*) as total')
            ->pluck('total', 'month')
            ->all();

        $languages = [];
        $byLocale = DB::table('submissions')
            ->where('context_id', $contextId)
            ->where('status', PKPSubmission::STATUS_PUBLISHED)
            ->groupBy('locale')
            ->selectRaw('locale, count(*) as total')
            ->orderByDesc('total')
            ->pluck('total', 'locale')
            ->all();
        $published = array_sum($byLocale);
        foreach ($byLocale as $locale => $total) {
            $languages[] = [
                'name' => $this->languageName((string) $locale),
                'count' => (int) $total,
                'percent' => $published ? (int) round($total * 100 / $published) : 0,
            ];
        }

        // Итоги рассмотрения: принятые - опубликованные и поставленные в
        // выпуск, отклонённые - с решением «Отклонить», в работе - поданные и
        // ещё не решённые.
        $byStatus = DB::table('submissions')
            ->where('context_id', $contextId)
            ->whereNotNull('date_submitted')
            ->groupBy('status')
            ->selectRaw('status, count(*) as total')
            ->pluck('total', 'status');
        $accepted = (int) ($byStatus[PKPSubmission::STATUS_PUBLISHED] ?? 0) + (int) ($byStatus[PKPSubmission::STATUS_SCHEDULED] ?? 0);
        $declined = (int) ($byStatus[PKPSubmission::STATUS_DECLINED] ?? 0);
        $inWork = (int) ($byStatus[PKPSubmission::STATUS_QUEUED] ?? 0);
        $all = $accepted + $declined + $inWork;

        return [
            'views' => $this->yearSeries($views),
            'submissions' => $this->yearSeries($submitted),
            'languages' => count($languages) > 1 ? $languages : [],
            // Меньше пяти решений - доля ничего не говорит.
            'acceptance' => $accepted + $declined >= 5 ? [
                'rate' => (int) round($accepted * 100 / ($accepted + $declined)),
                'accepted' => $accepted,
                'total' => $accepted + $declined,
            ] : null,
            'review' => $all >= 5 ? [
                'accepted' => $accepted,
                'declined' => $declined,
                'inWork' => $inWork,
                'total' => $all,
                'acceptedPercent' => (int) round($accepted * 100 / $all),
                'declinedPercent' => (int) round($declined * 100 / $all),
                'inWorkPercent' => 100 - (int) round($accepted * 100 / $all) - (int) round($declined * 100 / $all),
            ] : null,
            'submitted' => $all,
        ];
    }

    /**
     * Готовая разметка графиков для главной серии: шаблону остаётся вывести.
     */
    protected function journalChartsHtml(int $contextId): array
    {
        $charts = $this->journalCharts($contextId);
        $html = [
            'views' => null,
            'submissions' => null,
            'languages' => $charts['languages'],
            'acceptance' => $charts['acceptance'],
            'review' => $charts['review'],
            'submitted' => $charts['submitted'],
        ];
        foreach (['views' => 'line', 'submissions' => 'bar'] as $key => $kind) {
            if ($charts[$key]) {
                $title = __('plugins.themes.vestnik.charts.' . $key);
                $years = [];
                foreach ($charts[$key] as $year => $series) {
                    $years[$year] = [
                        'svg' => $this->monthChartSvg($series, $kind, $title . ', ' . $year),
                        'table' => $this->monthChartTable($series, $title),
                    ];
                }
                $html[$key] = [
                    'title' => $title,
                    'years' => $years,
                    'current' => array_key_last($years),
                ];
            }
        }
        return $html;
    }

    /**
     * Название языка на языке интерфейса: «Русский», «Қазақша», «English».
     */
    protected function languageName(string $locale): string
    {
        $metadata = Locale::getMetadata($locale);
        $name = $metadata ? $metadata->getDisplayName(Locale::getLocale()) : $locale;
        return mb_strtoupper(mb_substr($name, 0, 1)) . mb_substr($name, 1);
    }

    /**
     * Верх оси: круглое число не меньше максимума, делится на два шага.
     */
    protected function niceAxisMax(int $max): int
    {
        if ($max <= 4) {
            return 4;
        }
        $half = $max / 2;
        $power = 10 ** (int) floor(log10($half));
        foreach ([1, 2, 2.5, 5, 10] as $factor) {
            if ($factor * $power >= $half && fmod($factor * $power, 1) == 0) {
                return (int) ($factor * $power * 2);
            }
        }
        return (int) (10 * $power * 2);
    }

    /**
     * SVG-график по месяцам: линия с лёгкой заливкой или столбцы.
     *
     * @param array<int, array{month: string, short: string, full: string, value: int}> $series
     */
    protected function monthChartSvg(array $series, string $kind, string $title, int $width = 560, int $height = 200): string
    {
        $e = fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
        $left = 34;
        $right = $kind === 'line' ? 30 : 8;
        $top = 18;
        $bottom = 24;
        $plotWidth = $width - $left - $right;
        $plotHeight = $height - $top - $bottom;
        $count = count($series);
        $max = $this->niceAxisMax(max(array_column($series, 'value')));
        $band = $plotWidth / $count;
        $y = fn (int $value) => round($top + $plotHeight * (1 - $value / $max), 1);
        $x = fn (int $i) => round($left + $band * ($i + 0.5), 1);

        $svg = '<svg class="vestnik_chart__svg" viewBox="0 0 ' . $width . ' ' . $height . '" role="img" aria-label="' . $e($title) . '" preserveAspectRatio="xMidYMid meet">';
        foreach ([0, $max / 2, $max] as $tick) {
            $ty = $y((int) $tick);
            $svg .= '<line class="vestnik_chart__grid" x1="' . $left . '" x2="' . ($width - $right) . '" y1="' . $ty . '" y2="' . $ty . '"/>'
                . '<text class="vestnik_chart__axis" x="' . ($left - 6) . '" y="' . ($ty + 4) . '" text-anchor="end">' . $e(number_format($tick, 0, '', ' ')) . '</text>';
        }
        foreach ($series as $i => $point) {
            $svg .= '<text class="vestnik_chart__axis" x="' . $x($i) . '" y="' . ($height - 6) . '" text-anchor="middle">' . $e($point['short']) . '</text>';
        }

        if ($kind === 'line') {
            $points = [];
            foreach ($series as $i => $point) {
                $points[] = $x($i) . ',' . $y($point['value']);
            }
            $base = $y(0);
            $svg .= '<path class="vestnik_chart__area" d="M' . $x(0) . ',' . $base . ' L' . implode(' L', $points) . ' L' . $x($count - 1) . ',' . $base . ' Z"/>'
                . '<polyline class="vestnik_chart__line" points="' . implode(' ', $points) . '"/>';
            $last = $series[$count - 1];
            $svg .= '<circle class="vestnik_chart__dot" cx="' . $x($count - 1) . '" cy="' . $y($last['value']) . '" r="4"/>'
                . '<text class="vestnik_chart__value" x="' . ($x($count - 1) + 8) . '" y="' . ($y($last['value']) + 4) . '">' . $e($last['value']) . '</text>';
        } else {
            $barWidth = min(24, round($band * 0.55, 1));
            $peak = array_search(max(array_column($series, 'value')), array_column($series, 'value'), true);
            foreach ($series as $i => $point) {
                if ($point['value'] <= 0) {
                    continue;
                }
                $x0 = round($x($i) - $barWidth / 2, 1);
                $x1 = round($x0 + $barWidth, 1);
                $yt = $y($point['value']);
                $yb = $y(0);
                $r = min(4, $yb - $yt);
                $svg .= '<path class="vestnik_chart__bar" d="M' . $x0 . ',' . $yb . ' V' . ($yt + $r) . ' Q' . $x0 . ',' . $yt . ' ' . ($x0 + $r) . ',' . $yt
                    . ' H' . ($x1 - $r) . ' Q' . $x1 . ',' . $yt . ' ' . $x1 . ',' . ($yt + $r) . ' V' . $yb . ' Z"/>';
                if ($i === $peak) {
                    $svg .= '<text class="vestnik_chart__value" x="' . $x($i) . '" y="' . ($yt - 5) . '" text-anchor="middle">' . $e($point['value']) . '</text>';
                }
            }
        }

        // Области наведения шире самих меток: целиком полоса месяца.
        foreach ($series as $i => $point) {
            $svg .= '<rect class="vestnik_chart__hit" x="' . round($left + $band * $i, 1) . '" y="' . $top . '" width="' . round($band, 1) . '" height="' . $plotHeight . '"'
                . ' tabindex="0" role="img" aria-label="' . $e($point['full'] . ': ' . $point['value']) . '" data-tip="' . $e($point['full'] . ': ' . $point['value']) . '"><title>' . $e($point['full'] . ': ' . $point['value']) . '</title></rect>';
        }
        return $svg . '</svg>';
    }

    /**
     * Таблица с числами графика: для экранных дикторов и тех, кому так удобнее.
     *
     * @param array<int, array{month: string, short: string, full: string, value: int}> $series
     */
    protected function monthChartTable(array $series, string $title): string
    {
        $e = fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
        $rows = '';
        foreach ($series as $point) {
            $rows .= '<tr><th scope="row">' . $e($point['full']) . '</th><td>' . $e($point['value']) . '</td></tr>';
        }
        return '<details class="vestnik_chart__table"><summary>' . $e(__('plugins.themes.vestnik.charts.table')) . '</summary>'
            . '<table><thead><tr><th scope="col">' . $e(__('plugins.themes.vestnik.charts.month')) . '</th><th scope="col">' . $e($title) . '</th></tr></thead>'
            . '<tbody>' . $rows . '</tbody></table></details>';
    }

    /**
     * Просмотры и скачивания одной статьи.
     */
    protected function submissionStats(int $submissionId): array
    {
        $metrics = DB::table('metrics_submission')
            ->where('submission_id', $submissionId)
            ->selectRaw('assoc_type, sum(metric) as total')
            ->groupBy('assoc_type')
            ->pluck('total', 'assoc_type');

        return [
            'views' => (int) ($metrics[Application::ASSOC_TYPE_SUBMISSION] ?? 0),
            'downloads' => (int) ($metrics[Application::ASSOC_TYPE_SUBMISSION_FILE] ?? 0),
        ];
    }

    /**
     * Счётчики в содержании выпуска и на странице статьи.
     */
    public function addArticleMetrics(string $hookName, array $args): bool
    {
        // Шаблонный хук отдаёт [&$params, $smarty, &$output]: вывод третьим,
        // а не вторым, как у обычных хуков.
        /** @var \APP\template\TemplateManager $smarty */
        $smarty = $args[1];
        $output = &$args[2];

        $article = $smarty->getTemplateVars('article');
        if (!$article) {
            return false;
        }

        if ($hookName === 'Templates::Article::Details') {
            // Просмотры и скачивания статьи - в строке сведений под
            // названием; в колонке только обложка выпуска.
            $output .= $this->articleIssueCover($smarty);
            return false;
        }

        $stats = $this->submissionStats($article->getId());
        if (!$stats['views'] && !$stats['downloads']) {
            return false;
        }

        $inline = $hookName === 'Templates::Issue::Issue::Article';
        // «Просмотров: 7», а не «7 просмотров»: иначе на каждое число нужна
        // своя форма слова, и в казахском с английским она другая.
        $output .= '<div class="vestnik_metrics' . ($inline ? ' vestnik_metrics--inline' : '') . '">'
            . '<span class="vestnik_metrics__item">'
            . htmlspecialchars(__('plugins.themes.vestnik.metrics.views'), ENT_QUOTES, 'UTF-8')
            . ': <b>' . $stats['views'] . '</b></span>'
            . '<span class="vestnik_metrics__item">'
            . htmlspecialchars(__('plugins.themes.vestnik.metrics.downloads'), ENT_QUOTES, 'UTF-8')
            . ': <b>' . $stats['downloads'] . '</b></span>'
            . '</div>';

        return false;
    }

    /**
     * «Другие статьи выпуска» под аннотацией статьи.
     */
    public function addIssueArticles(string $hookName, array $args): bool
    {
        /** @var \APP\template\TemplateManager $smarty */
        $smarty = $args[1];
        $output = &$args[2];

        $article = $smarty->getTemplateVars('article');
        $issue = $smarty->getTemplateVars('issue');
        $context = $smarty->getTemplateVars('currentContext');
        if (!$article || !$issue || !$context) {
            return false;
        }

        $collector = Repo::submission()->getCollector();
        $others = $collector
            ->filterByContextIds([$context->getId()])
            ->filterByIssueIds([$issue->getId()])
            ->filterByStatus([PKPSubmission::STATUS_PUBLISHED])
            ->orderBy($collector::ORDERBY_SEQUENCE, $collector::ORDER_DIR_ASC)
            ->getMany()
            ->filter(fn ($submission) => $submission->getId() !== $article->getId())
            ->take(5);
        if ($others->isEmpty()) {
            return false;
        }

        $request = Application::get()->getRequest();
        $dispatcher = $request->getDispatcher();
        $e = fn (string $value) => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');

        $items = '';
        foreach ($others as $submission) {
            $publication = $submission->getCurrentPublication();
            if (!$publication) {
                continue;
            }
            $url = $dispatcher->url($request, Application::ROUTE_PAGE, null, 'article', 'view', [$submission->getBestId()]);
            $authors = trim((string) $publication->getShortAuthorString());
            $items .= '<li><a href="' . $e($url) . '">' . $e(html_entity_decode(strip_tags((string) $publication->getLocalizedFullTitle(null, 'html')), ENT_QUOTES | ENT_HTML5, 'UTF-8')) . '</a>'
                . ($authors !== '' ? '<span class="vestnik_issue_articles__authors">' . $e($authors) . '</span>' : '')
                . '</li>';
        }
        if ($items === '') {
            return false;
        }

        $issueUrl = $dispatcher->url($request, Application::ROUTE_PAGE, null, 'issue', 'view', [$issue->getBestIssueId()]);
        $output .= '<section class="item vestnik_issue_articles" aria-labelledby="vestnikIssueArticles">'
            . '<h2 class="label" id="vestnikIssueArticles">' . $e(__('plugins.themes.vestnik.article.issueArticles')) . '</h2>'
            . '<ol>' . $items . '</ol>'
            . '<a class="vestnik_issue_articles__all" href="' . $e($issueUrl) . '">'
            . $e(__('plugins.themes.vestnik.article.issueContents')) . ' <span aria-hidden="true">&rarr;</span></a>'
            . '</section>';

        return false;
    }

    /**
     * «Поделиться» в справочной колонке статьи: письмо и копирование ссылки.
     */
    public function addArticleShare(string $hookName, array $args): bool
    {
        /** @var \APP\template\TemplateManager $smarty */
        $smarty = $args[1];
        $output = &$args[2];

        $article = $smarty->getTemplateVars('article');
        $publication = $smarty->getTemplateVars('publication');
        if (!$article || !$publication) {
            return false;
        }

        $request = Application::get()->getRequest();
        $url = $request->getDispatcher()->url($request, Application::ROUTE_PAGE, null, 'article', 'view', [$article->getBestId()]);
        $title = html_entity_decode(strip_tags((string) $publication->getLocalizedFullTitle(null, 'html')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $e = fn (string $value) => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');

        // Текстовые ссылки вместо значков в кружках: так понятнее и без
        // декоративных оболочек.
        $label = __('plugins.themes.vestnik.share.email');
        $href = 'mailto:?subject=' . rawurlencode($title) . '&body=' . rawurlencode($url);
        $items = '<li><a class="vestnik_share__text" href="' . $e($href) . '">' . $e($label) . '</a></li>';

        $output .= '<section class="item vestnik_share" aria-labelledby="vestnikShareTitle" data-vestnik-share-url="' . $e($url) . '">'
            . '<h2 class="label" id="vestnikShareTitle">' . $e(__('plugins.themes.vestnik.share')) . '</h2>'
            . '<ul class="vestnik_share__list">' . $items . '</ul>'
            . '</section>';

        return false;
    }

    /**
     * Размер файла на кнопке: «PDF · 1,2 МБ».
     */
    public function addGalleySize(string $hookName, array $args): bool
    {
        $params = $args[0];
        $output = &$args[2];
        $galley = $params['galley'] ?? null;
        if (!$galley) {
            return false;
        }

        try {
            if ($galley instanceof \APP\issue\IssueGalley) {
                // PDF всего выпуска: размер хранится в записи файла выпуска.
                $size = (int) ($galley->getFile()?->getFileSize() ?? 0);
            } elseif ($galley->getData('submissionFileId')) {
                $submissionFile = Repo::submissionFile()->get((int) $galley->getData('submissionFileId'));
                $path = $submissionFile ? DB::table('files')->where('file_id', $submissionFile->getData('fileId'))->value('path') : null;
                $size = $path ? (int) app()->get('file')->fs->fileSize($path) : 0;
            } else {
                return false;
            }
        } catch (\Throwable $e) {
            return false;
        }
        if ($size <= 0) {
            return false;
        }

        $english = str_starts_with(Locale::getLocale(), 'en');
        if ($size >= 1048576) {
            $value = number_format($size / 1048576, 1, $english ? '.' : ',', '');
            $unit = $english ? 'MB' : 'МБ';
        } else {
            $value = (string) max(1, (int) round($size / 1024));
            $unit = $english ? 'KB' : 'КБ';
        }

        $output .= '<span class="vestnik_galley_size">' . htmlspecialchars($value . ' ' . $unit, ENT_QUOTES, 'UTF-8') . '</span>';
        return false;
    }

    /**
     * Обложка выпуска на странице статьи.
     */
    protected function articleIssueCover($smarty): string
    {
        $issue = $smarty->getTemplateVars('issue');
        $publication = $smarty->getTemplateVars('publication');
        if (!$issue || ($publication && $publication->getLocalizedData('coverImage')) || $issue->getLocalizedCoverImage()) {
            return '';
        }
        $request = Application::get()->getRequest();
        // Хук отдаёт Smarty_Internal_Template; новый шаблон создаёт сам Smarty.
        $template = ($smarty->smarty ?? $smarty)->createTemplate($this->getTemplateResource('frontend/components/vestnikCover.tpl'), $smarty);
        $template->assign([
            'mini' => true,
            'label' => $issue->getIssueIdentification(['showTitle' => false]),
            'series' => $smarty->getTemplateVars('vestnikTitle')['series'] ?? '',
        ]);
        $url = $request->getDispatcher()->url($request, Application::ROUTE_PAGE, null, 'issue', 'view', [$issue->getBestIssueId()]);
        return '<div class="item vestnik_article_issue">'
            . '<a class="vestnik_article_issue__cover" href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" tabindex="-1" aria-hidden="true">'
            . $template->fetch() . '</a>'
            . '<a class="vestnik_article_issue__name" href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">'
            . htmlspecialchars($issue->getIssueIdentification(), ENT_QUOTES, 'UTF-8') . '</a>'
            . '</div>';
    }

    /**
     * Название темы в списке тем оформления.
     */
    public function getDisplayName()
    {
        return __('plugins.themes.vestnik.name');
    }

    /**
     * Описание темы там же.
     */
    public function getDescription()
    {
        return __('plugins.themes.vestnik.description');
    }
}
