<?php

/**
 * @file plugins/generic/vestnikRules/SendReviewerApplicationMail.php
 *
 * Письма о заявках в рецензенты - фоновым заданием (контейнер jobs, с повторами
 * при сбое почты).
 *
 * @class SendReviewerApplicationMail
 */

namespace APP\plugins\generic\vestnikRules;

use APP\core\Application;
use APP\facades\Repo;
use Illuminate\Support\Facades\Mail;
use PKP\facades\Locale;
use PKP\jobs\BaseJob;
use PKP\mail\Mailable;

class SendReviewerApplicationMail extends BaseJob
{
    public $tries = 5;

    public int $backoff = 60;

    public function __construct(public string $type, public int $applicationId, public string $locale)
    {
        parent::__construct();
    }

    public function handle(): void
    {
        $application = ReviewerApplications::get($this->applicationId);
        if (!$application) {
            return;
        }
        $context = app()->get('context')->get((int) $application->context_id);
        $applicant = Repo::user()->get((int) $application->user_id, true);
        if (!$context || !$applicant) {
            return;
        }

        // Каждому получателю - на его языке писем (EmailLanguage): секретарям
        // и главным редакторам - на их языке, контактному адресу серии - на
        // основном языке серии, заявителю - на его языке.
        if (in_array($this->type, ['new', 'reminder'], true)) {
            $recipients = array_map(fn ($user) => [$user->getEmail(), $user->getFullName(), $user], ReviewerApplications::editors((int) $context->getId()));
            if (!$recipients && $context->getData('contactEmail')) {
                $recipients = [[$context->getData('contactEmail'), (string) $context->getData('contactName'), null]];
            }
        } else {
            $recipients = [[$applicant->getEmail(), $applicant->getFullName(), $applicant]];
        }
        $count = $this->type === 'reminder'
            ? ReviewerApplications::table()->where('context_id', $context->getId())->where('status', ReviewerApplications::PENDING)->count()
            : 0;

        foreach ($recipients as [$email, $name, $user]) {
            Locale::setLocale(EmailLanguage::forUser($user, $context));
            $params = [
                'name' => htmlspecialchars($applicant->getFullName()),
                'series' => htmlspecialchars($context->getLocalizedName()),
            ];
            if (in_array($this->type, ['new', 'reminder'], true)) {
                $params += ['count' => $count, 'url' => $this->url($context, 'reviewerapplications')];
            } else {
                $params += [
                    'reason' => $application->reason ? '<p>' . nl2br(htmlspecialchars($application->reason)) . '</p>' : '',
                    'url' => $this->url($context, $this->type === 'approved' ? 'peer-review' : 'reviewerapply'),
                ];
            }
            $mail = new Mailable();
            $mail->from($context->getData('supportEmail'), $context->getData('supportName'))
                ->to($email, $name)
                ->subject(__('plugins.generic.vestnikRules.reviewerApply.mail.' . $this->type . '.subject', $params))
                ->body(__('plugins.generic.vestnikRules.reviewerApply.mail.' . $this->type . '.body', $params));
            Mail::send($mail);
        }
    }

    private function url($context, string $page): string
    {
        $request = Application::get()->getRequest();
        return $request->getDispatcher()->url($request, Application::ROUTE_PAGE, $context->getPath(), $page);
    }
}
