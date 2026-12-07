<?php
/** Assign existing OJS users to a journal role and, optionally, its sections. */

use APP\core\Application;
use APP\facades\Repo;
use Illuminate\Support\Facades\DB;
use PKP\db\DAORegistry;

class EditorialRoles
{
    private const GROUPS = ['Journal manager', 'Journal editor', 'Section editor', 'Reviewer', 'Author'];

    public function prepare(array $row): array
    {
        $username = $row['username'] ?? '';
        $path = $row['journalPath'] ?? '';
        $groupName = $row['group'] ?? '';
        $sectionCodes = $row['sections'] ?? [];
        if (!in_array($groupName, self::GROUPS, true) || !is_array($sectionCodes) ||
            ($sectionCodes && $groupName !== 'Section editor')) {
            throw new RuntimeException("Invalid role or section binding: {$username}/{$path}");
        }
        $user = Repo::user()->getByUsername($username, true);
        $journal = DAORegistry::getDAO('JournalDAO')->getByPath($path);
        if (!$user || !$journal || !$journal->getData('enabled')) {
            throw new RuntimeException("Missing existing user or active journal: {$username}/{$path}");
        }
        $contextId = $journal->getId();
        $groupId = DB::table('user_group_settings as s')
            ->join('user_groups as g', 'g.user_group_id', '=', 's.user_group_id')
            ->where('g.context_id', $contextId)
            ->where('s.setting_name', 'name')
            ->where('s.locale', 'en')
            ->where('s.setting_value', $groupName)
            ->value('g.user_group_id');
        if (!$groupId) {
            throw new RuntimeException("Missing {$groupName} group in {$path}");
        }
        $sections = [];
        foreach (Repo::section()->getCollector()->filterByContextIds([$contextId])->getMany() as $section) {
            if ($section->getData('isInactive')) {
                continue;
            }
            foreach ((array) $section->getData('abbrev') as $abbrev) {
                if (in_array($abbrev, $sectionCodes, true)) {
                    $sections[$abbrev] = $section->getId();
                }
            }
        }
        if (count($sections) !== count(array_unique($sectionCodes))) {
            throw new RuntimeException("Unknown or repeated section code in {$path}");
        }
        return [$user->getId(), $contextId, (int) $groupId, array_values($sections)];
    }

    public function apply(array $prepared): array
    {
        [$userId, $contextId, $groupId, $sectionIds] = $prepared;
        $roleAdded = false;
        if (!DB::table('user_user_groups')->where('user_id', $userId)->where('user_group_id', $groupId)->exists()) {
            Repo::userGroup()->assignUserToGroup($userId, $groupId);
            $roleAdded = true;
        }
        $bindings = 0;
        $subEditorsDao = DAORegistry::getDAO('SubEditorsDAO');
        foreach ($sectionIds as $sectionId) {
            // SubEditorsDAO::editorExists() is broken in OJS 3.5.0-6.
            if (DB::table('subeditor_submission_group')
                ->where('context_id', $contextId)
                ->where('assoc_type', Application::ASSOC_TYPE_SECTION)
                ->where('assoc_id', $sectionId)
                ->where('user_id', $userId)
                ->where('user_group_id', $groupId)
                ->exists()) {
                continue;
            }
            $subEditorsDao->insertEditor($contextId, $sectionId, $userId, Application::ASSOC_TYPE_SECTION, $groupId);
            $bindings++;
        }
        return [$roleAdded, $bindings];
    }
}
