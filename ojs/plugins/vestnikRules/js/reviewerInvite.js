/**
 * Окно «Добавить рецензента» (модуль vestnikRules, EmailLanguage): текст
 * приглашения - на языке писем выбранного рецензента.
 */
(function ($) {
    'use strict';
    if (!$ || !$.pkp || !$.pkp.controllers || !$.pkp.controllers.grid) {
        return;
    }
    var reviewer = $.pkp.controllers.grid.users && $.pkp.controllers.grid.users.reviewer;
    if (!reviewer || !reviewer.AdvancedReviewerSearchHandler || !reviewer.form || !reviewer.form.AddReviewerFormHandler) {
        return;
    }

    function editorOf($form) {
        var $textarea = $form.find('textarea[name="personalMessage"]');
        return $textarea.length && window.tinyMCE ? window.tinyMCE.EditorManager.get($textarea.attr('id')) : null;
    }

    function setLocale($form, locale) {
        var $input = $form.find('input[name="vestnikMessageLocale"]');
        if (!$input.length) {
            $input = $('<input type="hidden" name="vestnikMessageLocale">').appendTo($form);
        }
        $input.val(locale || '');
    }

    /** Текст шаблона на языке рецензента; подставить, если текст не трогали. */
    function loadForReviewer($form) {
        var handler = $.pkp.classes.Handler.getHandler($form),
            reviewerId = $form.find('#reviewerId').val(),
            template = $form.find('[name="template"]').val(),
            editor = editorOf($form),
            before;
        if (!handler || !handler.templateUrl_ || !reviewerId || !template || !editor) {
            return;
        }
        before = editor.getContent();
        $.post(handler.templateUrl_, {template: template, reviewerId: reviewerId}, function (json) {
            if (!json || !json.status || !json.content) {
                return;
            }
            if (editor.getContent() !== before) {
                return; // редактор уже правит текст - не трогаем
            }
            editor.setContent(json.content);
            setLocale($form, json.vestnikLocale);
        }, 'json');
    }

    var assign = reviewer.AdvancedReviewerSearchHandler.prototype.handleReviewerAssign_;
    reviewer.AdvancedReviewerSearchHandler.prototype.handleReviewerAssign_ = function ($container, options, item) {
        var result = assign.apply(this, arguments);
        loadForReviewer($('#advancedSearchReviewerForm'));
        return result;
    };

    var update = reviewer.form.AddReviewerFormHandler.prototype.updateTemplate;
    reviewer.form.AddReviewerFormHandler.prototype.updateTemplate = function () {
        var result = update.apply(this, arguments),
            $form = this.getHtmlElement();
        setLocale($form, '');
        loadForReviewer($form);
        return result;
    };
}(window.jQuery));
