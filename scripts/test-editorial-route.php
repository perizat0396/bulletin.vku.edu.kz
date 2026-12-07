<?php
/** Temporary local integration test: submit one draft per journal and verify
 * automatic section-editor assignment. All created data is removed in finally.
 * The configured SMTP target must be the local Mailpit container.
 */
require(dirname(__FILE__) . '/bootstrap.php');
require(dirname(__FILE__) . '/editorial-roles.php');

use APP\core\Application;
use APP\core\PageRouter;
use APP\facades\Repo;
use Illuminate\Support\Facades\DB;
use PKP\cliTool\CommandLineTool;
use PKP\config\Config;
use PKP\context\Context;
use PKP\core\Core;
use PKP\core\PKPRequest;
use PKP\db\DAORegistry;
use PKP\security\Validation;

class StageFourContextRouter extends PageRouter
{
    public ?Context $cliContext = null;

    public function getContext(PKPRequest $request, bool $forceReload = false): ?Context
    {
        return $this->cliContext;
    }
}

class TestEditorialRouteTool extends CommandLineTool
{
    private array $submissionIds = [];
    private array $userIds = [];

    private function createTestUser(string $username, string $email): int
    {
        if (Repo::user()->getByUsername($username, true)) {
            throw new RuntimeException("Test username already exists: {$username}");
        }
        $user = Repo::user()->newDataObject();
        $user->setUsername($username);
        $user->setGivenName('Temporary', 'ru');
        $user->setFamilyName('Stage Four', 'ru');
        $user->setEmail($email);
        $user->setCountry('KZ');
        $user->setPassword(Validation::encryptCredentials($username, bin2hex(random_bytes(24))));
        $user->setDateRegistered(Core::getCurrentDate());
        $user->setMustChangePassword(true);
        $id = Repo::user()->add($user);
        $this->userIds[] = $id;
        return $id;
    }

    public function execute()
    {
        if (Config::getVar('email', 'smtp_server') !== 'mail') {
            throw new RuntimeException('This integration test requires the local Mailpit SMTP server');
        }
        $rows = json_decode(file_get_contents(dirname(__FILE__) . '/journals.json'), true, 512, JSON_THROW_ON_ERROR)['journals'];
        if (count($rows) !== 5) {
            throw new RuntimeException('Expected five journals');
        }
        $request = Application::get()->getRequest();
        $router = new StageFourContextRouter();
        $router->setApplication(Application::get());
        $request->setRouter($router);
        $roles = new EditorialRoles();
        $token = bin2hex(random_bytes(3));
        $baseline = [];
        $failure = null;

        try {
            $authorName = "stage4_author_{$token}";
            $authorId = $this->createTestUser($authorName, "stage4-author-{$token}@vestnik.test");
            foreach ($rows as $row) {
                $path = $row['path'];
                $journal = DAORegistry::getDAO('JournalDAO')->getByPath($path);
                $router->cliContext = $journal;
                $contextId = $journal->getId();
                $baseline[$contextId] = DB::table('submissions')->where('context_id', $contextId)->count();
                $editorName = "stage4_{$path}_{$token}";
                $editorId = $this->createTestUser($editorName, "stage4-{$path}-{$token}@vestnik.test");
                $sectionCodes = array_column($row['sections'], 'abbrev');

                $editor = $roles->prepare([
                    'username' => $editorName, 'journalPath' => $path,
                    'group' => 'Section editor', 'sections' => $sectionCodes,
                ]);
                $roles->apply($editor);
                $author = $roles->prepare([
                    'username' => $authorName, 'journalPath' => $path,
                    'group' => 'Author', 'sections' => [],
                ]);
                $roles->apply($author);
                $boundCount = DB::table('subeditor_submission_group')
                    ->where('context_id', $contextId)->where('user_id', $editorId)->count();
                if ($boundCount !== 6) {
                    throw new RuntimeException("Expected six editor section bindings in {$path}, got {$boundCount}");
                }

                $submission = Repo::submission()->newDataObject([
                    'contextId' => $contextId,
                    'submitterId' => $authorId,
                    'stageId' => WORKFLOW_STAGE_ID_SUBMISSION,
                    'submissionProgress' => 1,
                    'locale' => 'ru',
                ]);
                $publication = Repo::publication()->newDataObject([
                    'sectionId' => $editor[3][0],
                    'title' => ['ru' => "Temporary route check {$path} {$token}"],
                    'abstract' => ['ru' => 'Temporary local integration test.'],
                ]);
                $submissionId = Repo::submission()->add($submission, $publication, $journal);
                $this->submissionIds[$submissionId] = $journal;
                Repo::stageAssignment()->build($submissionId, $author[2], $authorId, false, true);
                $submission = Repo::submission()->get($submissionId);

                // Mail is intercepted by Mailpit; use the journal's configured sender.
                Repo::submission()->submit($submission, $journal);
                $assigned = DB::table('stage_assignments')
                    ->where('submission_id', $submissionId)
                    ->where('user_id', $editorId)
                    ->where('user_group_id', $editor[2])
                    ->exists();
                if (!$assigned) {
                    throw new RuntimeException("Editor not assigned to submitted article in {$path}");
                }
                // Other editors bound to the same sections (for example the
                // demonstration editor) are assigned as well; that is how OJS
                // works.
                $editorsOnSubmission = DB::table('stage_assignments')
                    ->where('submission_id', $submissionId)
                    ->where('user_group_id', $editor[2])
                    ->count();
                echo "{$path}: assigned to the correct editor (editors on submission: {$editorsOnSubmission})\n";
            }
        } catch (Throwable $error) {
            $failure = $error;
        } finally {
            foreach ($this->submissionIds as $submissionId => $journal) {
                $router->cliContext = $journal;
                $submission = Repo::submission()->get($submissionId);
                if ($submission) {
                    Repo::submission()->delete($submission);
                }
            }
            if ($this->userIds) {
                DB::table('subeditor_submission_group')->whereIn('user_id', $this->userIds)->delete();
            }
            foreach ($this->userIds as $userId) {
                $user = Repo::user()->get($userId);
                if ($user) {
                    Repo::user()->delete($user);
                }
            }
        }

        foreach ($baseline as $contextId => $count) {
            if (DB::table('submissions')->where('context_id', $contextId)->count() !== $count) {
                throw new RuntimeException("Test data remained in context {$contextId}");
            }
        }
        if ($failure) {
            throw $failure;
        }
        echo "Five routes verified; temporary articles and users removed\n";
    }
}

(new TestEditorialRouteTool($argv ?? []))->execute();
