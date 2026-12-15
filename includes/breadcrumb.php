<?php
/**
 * Builds the check sheet location breadcrumb: Department [ › Section ].
 * Consumed by includes/app_top.php as $breadcrumb.
 */
function build_checksheet_breadcrumb(PDO $pdo, array $department, string $current_route): array
{
    $crumbs = [];

    $stmt = $pdo->prepare('SELECT name, group_label FROM m_checksheet_section WHERE department_id = ? AND route = ? AND is_active = 1');
    $stmt->execute([$department['id'], $current_route]);
    $current = $stmt->fetch();
    $group = $current['group_label'] ?? '';

    // A grouped section (e.g. FO Pump) is its own top-level card on the landing
    // and hidden from the department's section list, so its breadcrumb reads
    // "FO Pump › Sheet" — not the department it technically belongs to — with
    // the group crumb leading to that group's own sheet picker.
    if ($group !== '') {
        $groupHref = 'select_group.php?department_id=' . $department['id'] . '&group=' . urlencode($group);
        $crumbs[] = ['label' => $group, 'href' => $groupHref, 'title' => 'Other check sheets in ' . $group];
        if ($current) {
            $crumbs[] = ['label' => $current['name'], 'href' => null]; // this page
        }
        return $crumbs;
    }

    // Ungrouped: Department [ › Section ].
    $crumbs[] = [
        'label' => $department['name'],
        // The department crumb opens that department's check sheet list; the Home
        // button (left) is the one that goes back to all departments.
        'href'  => 'select_section.php?department_id=' . $department['id'],
        'title' => 'Other check sheets in ' . $department['name'],
    ];

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM m_checksheet_section WHERE department_id = ? AND is_active = 1');
    $stmt->execute([$department['id']]);
    if ((int)$stmt->fetchColumn() > 1 && $current) {
        $crumbs[] = [
            'label' => $current['name'],
            'href'  => null, // this page
        ];
    }

    return $crumbs;
}
