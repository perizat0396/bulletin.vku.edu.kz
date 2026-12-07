<?php
/** Prepare the native OJS editorial masthead in the five journals.
 *  php tools/seed-masthead.php [tools/journals.json] [--dry-run]
 */
require(dirname(__FILE__) . '/bootstrap.php');

use APP\facades\Repo;
use PKP\cliTool\CommandLineTool;
use PKP\db\DAORegistry;
use PKP\security\Role;

class SeedMastheadTool extends CommandLineTool
{
    public function execute()
    {
        $jsonPath = $this->argv[0] ?? dirname(__FILE__) . '/journals.json';
        $dryRun = in_array('--dry-run', $this->argv, true);
        $rows = json_decode(file_get_contents($jsonPath), true, 512, JSON_THROW_ON_ERROR)['journals'];
        if (count($rows) !== 5) {
            throw new RuntimeException('Expected exactly five journals');
        }

        $journalDao = DAORegistry::getDAO('JournalDAO');
        $prepared = [];
        foreach ($rows as $row) {
            $journal = $journalDao->getByPath($row['path']);
            if (!$journal) {
                throw new RuntimeException("Missing journal {$row['path']}");
            }
            $groups = Repo::userGroup()->getSortedMastheadUserGroups($journal)->values()->all();
            $roles = array_map(fn ($group) => (int) $group->roleId, $groups);
            foreach ([Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR, Role::ROLE_ID_ASSISTANT] as $requiredRole) {
                if (!in_array($requiredRole, $roles, true)) {
                    throw new RuntimeException("Missing masthead role {$requiredRole} in {$row['path']}");
                }
            }
            // Keep the order selected in OJS, including any later custom roles.
            $prepared[] = [$journal, array_map(fn ($group) => (int) $group->id, $groups)];
        }

        foreach ($prepared as [$journal, $groupIds]) {
            $dirty = $journal->getData('enableEnrollmentMasthead') != 1
                || $journal->getData('enableEnrollmentMastheadReviewers') === null
                || (bool) $journal->getData('enableEnrollmentMastheadReviewers')
                || array_map('intval', (array) $journal->getData('mastheadUserGroupIds')) !== $groupIds;
            if ($dirty && !$dryRun) {
                $journal->setData('enableEnrollmentMasthead', true);
                // The journal uses double-blind review; reviewer identities stay private.
                $journal->setData('enableEnrollmentMastheadReviewers', false);
                $journal->setData('mastheadUserGroupIds', $groupIds);
                $journalDao->updateObject($journal);
            }
            echo $journal->getPath() . ': ' . ($dirty ? ($dryRun ? 'would update' : 'updated') : 'unchanged')
                . '; editor groups ' . implode(',', $groupIds) . '; reviewer list off' . "\n";
        }
    }
}

(new SeedMastheadTool($argv ?? []))->execute();
