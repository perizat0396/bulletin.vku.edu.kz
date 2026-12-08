/*
 * Улучшения страниц, которые нельзя сделать стилями, не копируя большие шаблоны
 * ядра.
 */
(function () {
    // Ключевые слова статьи: ядро выводит их одной строкой через запятую.
    // Делаем плашки, каждая ведёт в поиск по этому слову.
    function articleKeywords() {
        const value = document.querySelector('.obj_article_details .item.keywords .value');
        const searchUrl = document.body.dataset.vestnikSearch;
        if (!value || !searchUrl || value.children.length) return;

        const words = value.textContent.split(/[,;]/).map((w) => w.trim()).filter(Boolean);
        if (!words.length) return;

        const list = document.createElement('ul');
        list.className = 'vestnik_keywords';
        words.forEach((word) => {
            const url = new URL(searchUrl, location.href);
            url.searchParams.set('query', word);
            const item = document.createElement('li');
            const link = document.createElement('a');
            link.href = url.toString();
            link.textContent = word;
            item.appendChild(link);
            list.appendChild(item);
        });
        value.replaceChildren(list);
        value.closest('.item').classList.add('vestnik_keywords_item');
    }

    // Кнопка «Наверх» на длинных страницах: появляется после двух экранов.
    function backToTop() {
        const label = document.body.dataset.vestnikTop;
        if (!label) return;

        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'vestnik_to_top';
        button.setAttribute('aria-label', label);
        button.title = label;
        button.innerHTML = '<span class="fa fa-arrow-up" aria-hidden="true"></span>';
        button.addEventListener('click', () => {
            const smooth = !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            window.scrollTo({ top: 0, behavior: smooth ? 'smooth' : 'auto' });
            // Фокус - на заголовок страницы, иначе он остался бы на кнопке,
            // которая наверху прячется.
            const heading = document.querySelector('.pkp_structure_main h1') || document.querySelector('.pkp_structure_main');
            if (heading) {
                if (!heading.hasAttribute('tabindex')) heading.setAttribute('tabindex', '-1');
                heading.focus({ preventScroll: true });
            }
        });
        document.body.appendChild(button);

        let ticking = false;
        const update = () => {
            button.classList.toggle('is-visible', window.scrollY > window.innerHeight * 2);
            ticking = false;
        };
        window.addEventListener('scroll', () => {
            if (!ticking) {
                ticking = true;
                window.requestAnimationFrame(update);
            }
        }, { passive: true });
        update();
    }

    // Кнопка «Копировать» у блока «Как цитировать» и у DOI статьи.
    // Цитата копируется в том формате, который выбран сейчас.
    function copyText(text) {
        if (navigator.clipboard && window.isSecureContext) {
            return navigator.clipboard.writeText(text).catch(() => copyFallback(text));
        }
        return copyFallback(text);
    }

    // Запасной путь для браузеров без доступа к буферу обмена.
    function copyFallback(text) {
        const area = document.createElement('textarea');
        area.value = text;
        area.setAttribute('readonly', '');
        area.style.position = 'fixed';
        area.style.opacity = '0';
        document.body.appendChild(area);
        area.select();
        const ok = document.execCommand('copy');
        area.remove();
        return ok ? Promise.resolve() : Promise.reject(new Error('copy failed'));
    }

    function copyButton(getText, label, extraClass) {
        const copyLabel = document.body.dataset.vestnikCopy;
        const doneLabel = document.body.dataset.vestnikCopied;
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'vestnik_copy' + (extraClass ? ' ' + extraClass : '');
        button.innerHTML = '<span class="fa fa-clipboard" aria-hidden="true"></span><span class="vestnik_copy__text"></span>';
        const text = button.querySelector('.vestnik_copy__text');
        text.textContent = copyLabel;
        if (label) button.setAttribute('aria-label', label);
        let timer;
        button.addEventListener('click', () => {
            copyText(getText()).then(() => {
                text.textContent = doneLabel;
                button.classList.add('is-done');
                if (label) button.setAttribute('aria-label', doneLabel);
                clearTimeout(timer);
                timer = setTimeout(() => {
                    text.textContent = copyLabel;
                    button.classList.remove('is-done');
                    if (label) button.setAttribute('aria-label', label);
                }, 2000);
            }).catch(() => {});
        });
        return button;
    }

    function articleCopy() {
        if (!document.body.dataset.vestnikCopy) return;

        const output = document.getElementById('citationOutput');
        const citation = output && output.closest('.item.citation');
        if (citation) {
            const formats = citation.querySelector('.citation_formats');
            const button = copyButton(() => output.innerText.trim(), '', 'vestnik_copy--citation');
            const row = document.createElement('div');
            row.className = 'vestnik_citation_actions';
            row.appendChild(button);
            if (formats) row.appendChild(formats);
            output.parentElement.after(row);
            citation.classList.add('vestnik_citation_card');
        }

        const doi = document.querySelector('.obj_article_details .main_entry .item.doi .value a');
        if (doi) {
            doi.after(copyButton(() => doi.href, document.body.dataset.vestnikCopyDoi, 'vestnik_copy--icon'));
        }
    }

    // Кнопка «Показать пароль» у полей пароля на входе, регистрации и смене
    // пароля: длинный пароль проще проверить глазами, чем набрать заново после
    // ошибки.
    function signupPassword() {
        const notes = document.getElementById('vestnikPasswordNotes');
        const password = document.getElementById('password');
        const repeat = document.getElementById('password2');
        if (!notes || !password || !repeat) return;
        const min = parseInt(notes.dataset.min, 10) || 0;
        let common = [];
        try {
            common = JSON.parse(notes.dataset.common || '[]');
        } catch (e) {
            common = [];
        }
        const value = (id) => (document.getElementById(id)?.value || '').trim().toLowerCase();
        const message = (rule) => notes.querySelector(`li[data-rule="${rule}"]`)?.textContent.trim() || '';
        const update = () => {
            const typed = password.value;
            const normalized = typed.replace(/\s+/gu, '').toLowerCase();
            const email = value('email');
            const identities = [value('username'), email, email.split('@')[0]].filter(Boolean);
            const broken = {
                length: typed !== '' && [...typed].length < min,
                common: normalized !== '' && common.includes(normalized),
                repeated: /^(.)\1+$/u.test(normalized),
                identity: normalized !== '' && identities.includes(normalized),
                match: repeat.value !== '' && repeat.value !== typed,
            };
            notes.querySelectorAll('li[data-rule]').forEach((li) => {
                li.hidden = !broken[li.dataset.rule];
            });
            const first = ['length', 'common', 'repeated', 'identity'].find((rule) => broken[rule]);
            password.setCustomValidity(first ? message(first) : '');
            password.setAttribute('aria-invalid', first ? 'true' : 'false');
            repeat.setCustomValidity(broken.match ? message('match') : '');
            repeat.setAttribute('aria-invalid', broken.match ? 'true' : 'false');
        };
        [password, repeat, document.getElementById('username'), document.getElementById('email')].forEach((input) => {
            input?.addEventListener('input', update);
        });
        update();
    }

    // Регистрация: «Опыт и публикации» в заявке в рецензенты обязательны,
    // если отмечена заявка и в профиле нет учёной степени (то же проверяет
    // сервер - модуль vestnikRules, ReviewerApplications).
    function signupReviewerApply() {
        const apply = document.getElementById('vestnikReviewerApply');
        const experience = document.getElementById('vestnikReviewerExperience');
        const degree = document.getElementById('vestnikAcademicDegree');
        const box = document.getElementById('reviewerInterests');
        if (!apply || !experience || !degree || !box) return;
        let degrees = [];
        try {
            degrees = JSON.parse(box.dataset.degrees || '[]');
        } catch (e) {
            degrees = [];
        }
        const mark = box.querySelector('label[for="vestnikReviewerExperience"] .vestnik_signup__req');
        const topics = document.getElementById('interests');
        // На портале - ещё и выбор серии для заявки.
        const series = document.getElementById('vestnikReviewerContext');
        const update = () => {
            const needed = apply.checked && degrees.includes(degree.value);
            if (topics) topics.required = apply.checked;
            if (series) series.required = apply.checked;
            experience.required = needed;
            experience.minLength = needed ? 20 : 0;
            if (mark) mark.hidden = !needed;
        };
        apply.addEventListener('change', update);
        degree.addEventListener('change', update);
        update();
    }

    function passwordToggle() {
        const showLabel = document.body.dataset.vestnikShowPassword;
        const hideLabel = document.body.dataset.vestnikHidePassword;
        if (!showLabel || !hideLabel) return;

        document.querySelectorAll('.pkp_structure_main form.cmp_form input[type="password"]').forEach((input) => {
            const wrap = document.createElement('span');
            wrap.className = 'vestnik_password';
            input.before(wrap);
            wrap.appendChild(input);

            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'vestnik_password__toggle';
            button.setAttribute('aria-label', showLabel);
            button.setAttribute('aria-pressed', 'false');
            if (input.id) button.setAttribute('aria-controls', input.id);
            button.title = showLabel;
            button.innerHTML = '<span class="fa fa-eye" aria-hidden="true"></span>';
            const icon = button.firstElementChild;
            button.addEventListener('click', (event) => {
                // Кнопка внутри label: без этого клик уходил бы в поле.
                event.preventDefault();
                const shown = input.type === 'text';
                input.type = shown ? 'password' : 'text';
                const label = shown ? showLabel : hideLabel;
                button.setAttribute('aria-label', label);
                button.setAttribute('aria-pressed', shown ? 'false' : 'true');
                button.title = label;
                icon.className = 'fa ' + (shown ? 'fa-eye' : 'fa-eye-slash');
            });
            wrap.appendChild(button);
        });
    }

    // Реквизиты в подвале приходят из настройки pageFooter обычными абзацами.
    function footerContacts() {
        const phonePattern = /\+?\d[\d\s()-]{7,}\d/;
        document.querySelectorAll('.pkp_footer_content .vestnik_footer p').forEach((p) => {
            let icon = 'fa-map-marker';
            if (p.querySelector('a[href^="mailto:"]')) {
                icon = 'fa-envelope';
            } else if (!p.querySelector('a') && phonePattern.test(p.textContent)) {
                icon = 'fa-phone';
                const walker = document.createTreeWalker(p, NodeFilter.SHOW_TEXT);
                let node;
                while ((node = walker.nextNode())) {
                    const match = node.textContent.match(phonePattern);
                    if (!match) continue;
                    const rest = node.splitText(match.index);
                    rest.splitText(match[0].length);
                    const link = document.createElement('a');
                    link.href = 'tel:' + match[0].replace(/[^\d+]/g, '');
                    link.textContent = match[0];
                    rest.replaceWith(link);
                    break;
                }
            }
            p.classList.add('vestnik_footer__line');
            const mark = document.createElement('span');
            mark.className = 'vestnik_footer__icon fa ' + icon;
            mark.setAttribute('aria-hidden', 'true');
            p.prepend(mark);
        });
    }

    // Поиск: слова запроса подсвечиваются в названиях и авторах найденных
    // статей, чтобы было видно, почему статья попала в результаты.
    function searchHighlight() {
        const input = document.querySelector('.page_search input[name="query"]');
        const results = document.querySelectorAll('.page_search .vestnik_result :is(.vestnik_result__title, .vestnik_result__authors)');
        if (!input || !input.value.trim() || !results.length) return;

        const words = input.value.trim().split(/\s+/)
            .map((w) => w.replace(/["'«»()*]/g, ''))
            .filter((w) => w.length >= 3 && !/^(and|or|not|и|или|не|және|немесе)$/i.test(w))
            .map((w) => w.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'));
        if (!words.length) return;
        const pattern = new RegExp('(' + words.join('|') + ')', 'giu');

        results.forEach((root) => {
            const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
            const nodes = [];
            while (walker.nextNode()) nodes.push(walker.currentNode);
            nodes.forEach((node) => {
                if (!pattern.test(node.textContent)) return;
                pattern.lastIndex = 0;
                const parts = node.textContent.split(pattern);
                const fragment = document.createDocumentFragment();
                parts.forEach((part, index) => {
                    if (!part) return;
                    if (index % 2) {
                        const mark = document.createElement('mark');
                        mark.className = 'vestnik_mark';
                        mark.textContent = part;
                        fragment.appendChild(mark);
                    } else {
                        fragment.appendChild(document.createTextNode(part));
                    }
                });
                node.replaceWith(fragment);
            });
        });
    }

    // «Поделиться»: в конец списка сервисов - кнопка копирования ссылки.
    function shareCopy() {
        const share = document.querySelector('.vestnik_share[data-vestnik-share-url]');
        const label = document.body.dataset.vestnikCopyLink;
        if (!share || !label || !document.body.dataset.vestnikCopy) return;
        // Текстовая кнопка «Скопировать ссылку» рядом с «Отправить по почте».
        const item = document.createElement('li');
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'vestnik_share__text vestnik_share__copy';
        button.textContent = label;
        let timer;
        button.addEventListener('click', () => {
            copyText(share.dataset.vestnikShareUrl).then(() => {
                button.textContent = document.body.dataset.vestnikCopied || label;
                button.classList.add('is-done');
                clearTimeout(timer);
                timer = setTimeout(() => {
                    button.textContent = label;
                    button.classList.remove('is-done');
                }, 2000);
            }).catch(() => {});
        });
        item.appendChild(button);
        share.querySelector('.vestnik_share__list').appendChild(item);
    }

    // Закреплённая шапка на ПК: служебная полоса уезжает вверх, название
    // журнала и меню остаются.
    function stickyHeader() {
        const head = document.querySelector('.pkp_structure_head');
        const topbar = document.querySelector('.vestnik_topbar');
        if (!head || !topbar) return;
        const root = document.documentElement;
        const measure = () => {
            root.style.setProperty('--vestnik-topbar-h', topbar.offsetHeight + 'px');
        };
        let ticking = false;
        const update = () => {
            head.classList.toggle('is-stuck', window.scrollY > topbar.offsetHeight + 40);
            ticking = false;
        };
        measure();
        update();
        window.addEventListener('resize', measure);
        window.addEventListener('scroll', () => {
            if (!ticking) {
                ticking = true;
                window.requestAnimationFrame(update);
            }
        }, { passive: true });
    }

    // Телефон, страница статьи: когда кнопка файла уходит за верх экрана,
    // внизу появляется полоса с той же кнопкой - статью можно открыть,
    // не листая назад.
    function articleFileBar() {
        const galley = document.querySelector('.obj_article_details .entry_details .galleys .obj_galley_link');
        if (!galley || !('IntersectionObserver' in window)) return;
        const bar = document.createElement('div');
        bar.className = 'vestnik_file_bar';
        const link = galley.cloneNode(true);
        link.removeAttribute('id');
        link.removeAttribute('aria-labelledby');
        bar.appendChild(link);
        document.body.appendChild(bar);
        const observer = new IntersectionObserver((entries) => {
            entries.forEach((entry) => {
                const above = !entry.isIntersecting && entry.boundingClientRect.top < 0;
                bar.classList.toggle('is-visible', above);
            });
        });
        observer.observe(galley);
    }

    // Мобильное меню: разделы («О журнале», «Информация») раскрываются по
    // нажатию, а не выводятся сразу длинным списком на три экрана.
    function mobileMenuSections() {
        const phone = window.matchMedia('(max-width: 991px)');
        const mobile = {
            get matches() {
                return phone.matches || document.documentElement.classList.contains('vestnik_nav_compact');
            },
        };
        const items = document.querySelectorAll('#navigationPrimary > li');
        const syncs = [];
        const plain = () => {
            if (!mobile.matches) return;
            document.querySelectorAll('#navigationPrimary > li > a[data-toggle]').forEach((toggle) => {
                if (window.jQuery && window.jQuery.fn.dropdown) window.jQuery(toggle).dropdown('dispose');
                toggle.removeAttribute('data-toggle');
                toggle.removeAttribute('aria-haspopup');
                toggle.removeAttribute('id');
                toggle.parentElement.classList.remove('show');
                const submenu = toggle.parentElement.querySelector(':scope > ul');
                if (submenu) {
                    submenu.classList.remove('dropdown-menu', 'show');
                    submenu.removeAttribute('aria-labelledby');
                    submenu.removeAttribute('style');
                    submenu.removeAttribute('x-placement');
                }
            });
            syncs.forEach((sync) => sync());
        };
        items.forEach((item, index) => {
            const toggle = item.querySelector(':scope > a');
            const submenu = item.querySelector(':scope > ul');
            if (!toggle || !submenu) return;
            if (!submenu.id) submenu.id = 'vestnikNavSection' + (index + 1);
            item.classList.add('vestnik_nav_section');
            const current = Array.from(submenu.querySelectorAll('a')).some((a) => a.href === location.href.split('#')[0]);
            item.classList.toggle('is-open', current);
            const sync = () => {
                if (mobile.matches) {
                    toggle.setAttribute('aria-expanded', item.classList.contains('is-open') ? 'true' : 'false');
                    toggle.setAttribute('aria-controls', submenu.id);
                } else if (!toggle.hasAttribute('data-toggle')) {
                    toggle.removeAttribute('aria-expanded');
                    toggle.removeAttribute('aria-controls');
                }
            };
            toggle.addEventListener('click', (event) => {
                if (!mobile.matches || toggle.hasAttribute('data-toggle')) return;
                event.preventDefault();
                item.classList.toggle('is-open');
                sync();
            });
            syncs.push(sync);
        });
        plain();
        syncs.forEach((sync) => sync());
        // Обработчик main.js срабатывает на тех же событиях: ждём его.
        const later = () => window.setTimeout(plain, 0);
        window.addEventListener('resize', later);
        window.addEventListener('load', later);
        document.addEventListener('vestnik:navmode', later);
        // Меню снова встало строкой: открытая кнопкой шторка закрывается,
        // чтобы при следующем сужении окна она не оказалась открытой.
        document.addEventListener('vestnik:navmode', () => {
            if (mobile.matches) return;
            document.getElementById('vestnikSiteNav')?.classList.remove('pkp_site_nav_menu--isOpen');
            document.querySelector('.pkp_site_nav_toggle')?.classList.remove('pkp_site_nav_toggle--transform');
        });
        if (window.jQuery) window.jQuery(later);
    }

    // Текущий раздел в меню шапки и в колонке «Разделы журнала»: ссылка на
    // открытую страницу подсвечена, у пункта с подменю - сам пункт.
    function currentNav() {
        // Адрес с /index.php/ и без него - одна и та же страница.
        const clean = (path) => path.replace(/^\/index\.php(?=\/)/, '').replace(/\/+$/, '');
        const here = clean(location.pathname);
        const inArchive = /\/(issue\/view|article\/view)\//.test(here + '/');
        const links = document.querySelectorAll('#navigationPrimary a[href], .vestnik_aside_links a[href]');
        let archiveLink = null;
        let found = false;
        const mark = (link) => {
            link.classList.add('is-current');
            link.setAttribute('aria-current', 'page');
            // «Разделы журнала» в боковой колонке: группа с открытой
            // страницей раскрыта и выделена.
            const group = link.closest('.vestnik_aside_group');
            if (group) {
                group.open = true;
                group.classList.add('has-current');
            }
            const sub = link.closest('#navigationPrimary > li > ul');
            if (sub) {
                const top = sub.parentElement.querySelector(':scope > a');
                if (top) top.classList.add('is-current');
            }
        };
        links.forEach((link) => {
            let path;
            try {
                path = clean(new URL(link.href, location.href).pathname);
            } catch (e) {
                return;
            }
            if (path === here) {
                mark(link);
                found = true;
            } else if (!archiveLink && /\/issue\/archive$/.test(path) && link.closest('#navigationPrimary')) {
                archiveLink = link;
            }
        });
        if (!found && inArchive && archiveLink) {
            archiveLink.classList.add('is-current');
        }
    }

    // Выпадающие меню на ПК: край списка ровняем по кнопке пункта, а не по
    // пункту - у кнопки отрицательный отступ из темы ядра.
    function dropdownOffset() {
        const update = (li) => {
            const toggle = li.querySelector(':scope > a');
            if (!toggle) return;
            const box = li.getBoundingClientRect();
            const button = toggle.getBoundingClientRect();
            li.style.setProperty('--vestnik-dd-left', Math.round(button.left - box.left) + 'px');
            li.style.setProperty('--vestnik-dd-right', Math.round(box.right - button.right) + 'px');
        };
        document.querySelectorAll('#navigationPrimary > li, .vestnik_topbar .pkp_navigation_user > li').forEach((li) => {
            // data-toggle ставит скрипт стандартной темы позже нашего:
            // пункт с подменю узнаём по вложенному списку.
            const toggle = li.querySelector(':scope > a');
            if (!toggle || !li.querySelector(':scope > ul')) return;
            update(li);
            toggle.addEventListener('click', () => update(li), true);
            toggle.addEventListener('mouseenter', () => update(li));
        });
    }

    // Подсказка графиков: месяц и число над полосой месяца при наведении
    // мышью и при переходе клавишей Tab. Без скрипта остаётся <title>.
    function chartTips() {
        const targets = document.querySelectorAll('.vestnik_chart [data-tip]');
        if (!targets.length) return;
        const tip = document.createElement('div');
        tip.className = 'vestnik_chart_tip';
        tip.setAttribute('role', 'status');
        tip.hidden = true;
        document.body.appendChild(tip);
        const show = (event) => {
            const box = event.currentTarget.getBoundingClientRect();
            tip.textContent = event.currentTarget.dataset.tip;
            tip.style.left = (box.left + box.width / 2 + window.scrollX) + 'px';
            tip.style.top = (box.top + window.scrollY - 6) + 'px';
            tip.hidden = false;
        };
        const hide = () => {
            tip.hidden = true;
        };
        targets.forEach((target) => {
            // Своя подсказка заменяет системную, иначе их две.
            const title = target.querySelector('title');
            if (title) title.remove();
            target.addEventListener('pointerenter', show);
            target.addEventListener('focus', show);
            target.addEventListener('pointerleave', hide);
            target.addEventListener('blur', hide);
        });
    }

    // «Цитировать» в результатах поиска: ссылка на статью в основном стиле
    // журнала берётся у модуля Citation Style Language по нажатию и сразу
    // копируется.
    function searchCite() {
        const doneLabel = document.body.dataset.vestnikCopied;
        document.querySelectorAll('.vestnik_result__cite[data-citation-url]').forEach((button) => {
            const label = button.textContent;
            let citation = '';
            let timer;
            button.addEventListener('click', () => {
                const ready = citation
                    ? Promise.resolve(citation)
                    : fetch(button.dataset.citationUrl, { credentials: 'same-origin' })
                        .then((response) => response.json())
                        .then((data) => {
                            if (!data || !data.status || !data.content) throw new Error('no citation');
                            const box = document.createElement('div');
                            box.innerHTML = data.content;
                            citation = box.textContent.replace(/\s+/g, ' ').trim();
                            return citation;
                        });
                ready.then(copyText).then(() => {
                    if (!doneLabel) return;
                    button.textContent = doneLabel;
                    button.classList.add('is-done');
                    clearTimeout(timer);
                    timer = setTimeout(() => {
                        button.textContent = label;
                        button.classList.remove('is-done');
                    }, 2000);
                }).catch(() => {});
            });
        });
    }

    // Переключатель годов у графиков на главной серии: кнопка показывает
    // свой год, остальные скрывает. Без скрипта виден последний год.
    function chartYears() {
        document.querySelectorAll('.vestnik_chart__years').forEach((group) => {
            const figure = group.closest('.vestnik_chart');
            if (!figure) return;
            group.querySelectorAll('button[data-year]').forEach((button) => {
                button.addEventListener('click', () => {
                    const year = button.dataset.year;
                    group.querySelectorAll('button[data-year]').forEach((other) => {
                        other.setAttribute('aria-pressed', other === button ? 'true' : 'false');
                    });
                    figure.querySelectorAll('.vestnik_chart__panel').forEach((panel) => {
                        panel.hidden = panel.dataset.year !== year;
                    });
                });
            });
        });
    }

    function init() {
        chartTips();
        chartYears();
        currentNav();
        dropdownOffset();
        articleKeywords();
        articleCopy();
        passwordToggle();
        signupPassword();
        signupReviewerApply();
        footerContacts();
        searchHighlight();
        searchCite();
        shareCopy();
        stickyHeader();
        articleFileBar();
        mobileMenuSections();
        backToTop();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init, { once: true });
    } else {
        init();
    }
})();
