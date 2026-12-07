<?php

/**
 * @file plugins/generic/vestnikRules/PrecheckUnavailable.php
 */

namespace APP\plugins\generic\vestnikRules;

/** Контейнер автопроверки не отвечает или вернул ошибку. */
class PrecheckUnavailable extends \RuntimeException
{
}
