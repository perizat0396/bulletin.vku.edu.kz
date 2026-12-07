<?php
/** Assign existing staff accounts to roles in one or more journals.
 *  php tools/assign-editorial-roles.php staff-assignments.json --dry-run
 *  php tools/assign-editorial-roles.php staff-assignments.json
 */
require(dirname(__FILE__) . '/bootstrap.php');
require(dirname(__FILE__) . '/editorial-roles.php');

use PKP\cliTool\CommandLineTool;

class AssignEditorialRolesTool extends CommandLineTool
{
    public function execute()
    {
        $jsonPath = $this->argv[0] ?? dirname(__FILE__) . '/staff-assignments.json';
        if (!is_file($jsonPath)) {
            throw new RuntimeException("Missing assignment file: {$jsonPath}");
        }
        $rows = json_decode(file_get_contents($jsonPath), true, 512, JSON_THROW_ON_ERROR)['assignments'] ?? [];
        if (!$rows) {
            throw new RuntimeException('No staff assignments');
        }
        $roles = new EditorialRoles();
        $prepared = [];
        $seen = [];
        foreach ($rows as $row) {
            $key = ($row['username'] ?? '') . '|' . ($row['journalPath'] ?? '') . '|' . ($row['group'] ?? '');
            if (isset($seen[$key])) {
                throw new RuntimeException("Duplicate assignment: {$key}");
            }
            $seen[$key] = true;
            $prepared[] = [$row, $roles->prepare($row)];
        }
        $dryRun = in_array('--dry-run', $this->argv, true);
        foreach ($prepared as [$row, $resolved]) {
            [$added, $bindings] = $dryRun ? [false, 0] : $roles->apply($resolved);
            echo "{$row['username']} / {$row['journalPath']} / {$row['group']}: "
                . ($dryRun ? 'validated' : (($added ? 'new role' : 'existing role') . ", {$bindings} section bindings"))
                . "\n";
        }
        echo $dryRun ? "No changes made\n" : "Staff assignments ready\n";
    }
}

(new AssignEditorialRolesTool($argv ?? []))->execute();
