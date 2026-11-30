<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\SchoolClass;
use App\Models\SiteSetting;
use App\Models\Student;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Dashboard shortcuts: carousel links + welcome chips on every staff dashboard.
 * Carousel menu = read from the granted_modules sidebar partial (collectAll mode), so a new menu item shows up on the
 * Site Settings tab without touching this file. Chips = the CHIPS registry below (each needs its own count query).
 * Selection = site_settings.dashboard_shortcuts JSON {"carousel":[keys],"chips":[keys]}; NULL = defaults.
 */
class DashboardShortcutsService
{
    // Carousel key = route name (+ "?query" when the sidebar link has one)
    public const DEFAULT_CAROUSEL = [
        'students.create', 'students.index', 'attendance.index', 'staff_attendance.report', 'fee_vouchers.index',
        'concessions.index', 'exam_schedule.index', 'marksheet.index', 'class_timetable.index', 'home_work.index',
    ];

    public const DEFAULT_CHIPS = ['current_session', 'active_students', 'total_staff', 'classes', 'present_today', 'pending_admissions'];

    // Own icon + colour for the original 10 items; every other item uses its menu group icon + a rotating colour
    private const ITEM_STYLE = [
        'students.create'         => ['bx bx-user-plus', 'success'],
        'students.index'          => ['bx bxs-graduation', 'primary'],
        'attendance.index'        => ['bx bx-calendar-check', 'info'],
        'staff_attendance.report' => ['bx bx-id-card', 'warning'],
        'fee_vouchers.index'      => ['bx bx-receipt', 'danger'],
        'concessions.index'       => ['bx bx-purchase-tag', 'success'],
        'exam_schedule.index'     => ['bx bx-calendar-event', 'primary'],
        'marksheet.index'         => ['bx bx-spreadsheet', 'info'],
        'class_timetable.index'   => ['bx bx-time-five', 'warning'],
        'home_work.index'         => ['bx bx-book-open', 'danger'],
    ];

    private const COLORS = ['success', 'primary', 'info', 'warning', 'danger'];

    // Welcome chips: key => label, icon, route (+ params), permission. Add a chip = one entry here + one arm in chipValue().
    public const CHIPS = [
        'current_session'    => ['label' => 'Current Session',    'icon' => 'bx bx-calendar-event', 'route' => 'academic_years.index', 'params' => [],                   'can' => 'access-academics'],
        'active_students'    => ['label' => 'Active Students',    'icon' => 'bx bxs-graduation',    'route' => 'students.index',       'params' => [],                   'can' => 'access-students'],
        'total_staff'        => ['label' => 'Total Staff',        'icon' => 'bx bxs-user-badge',    'route' => 'teacher.index',        'params' => [],                   'can' => 'access-teacher'],
        'classes'            => ['label' => 'Classes',            'icon' => 'bx bxs-school',        'route' => 'classes.index',        'params' => [],                   'can' => 'access-academics'],
        'present_today'      => ['label' => 'Present Today',      'icon' => 'bx bx-check-circle',   'route' => 'attendance.index',     'params' => [],                   'can' => 'access-attendance'],
        'pending_admissions' => ['label' => 'Pending Admissions', 'icon' => 'bx bx-time-five',      'route' => 'students.index',       'params' => ['status' => 'pending'], 'can' => 'access-students'],
    ];

    // Grouped carousel menu: [['title','icon','items' => [['key','label','icon','color','route','query','perms']]]]
    public function menu(): array
    {
        $partial = resource_path('views/admin/body/partials/granted_modules.blade.php');
        // key changes when the partial or a routes file changes, so no manual cache clear is needed after an upload
        $stamp = md5(filemtime($partial) . '|' . filemtime(base_path('routes/front_office.php')) . '|' . filemtime(base_path('routes/web.php')));

        return Cache::rememberForever('dashboard_shortcuts.menu.' . $stamp, fn() => $this->buildMenu());
    }

    private function buildMenu(): array
    {
        $html = view('admin.body.partials.granted_modules', ['collectAll' => true])->render();

        $dom = new \DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8" ?><ul>' . $html . '</ul>');
        libxml_clear_errors();
        $xpath = new \DOMXPath($dom);

        $groups = [];
        $seen = [];
        $colorIndex = 0;

        foreach ($xpath->query('//a[contains(concat(" ", normalize-space(@class), " "), " has-arrow ")][.//div[contains(@class, "menu-title")]]') as $parentLink) {
            $title = trim(preg_replace('/\s+\(More\)$/', '', $xpath->query('.//div[contains(@class, "menu-title")]', $parentLink)->item(0)->textContent));
            $iconNode = $xpath->query('.//div[contains(@class, "parent-icon")]/i', $parentLink)->item(0);
            $groupIcon = $iconNode ? trim($iconNode->getAttribute('class')) : 'bx bx-link';
            $li = $parentLink->parentNode;

            $items = [];
            foreach ($xpath->query('.//ul//a[@href]', $li) as $a) {
                $href = trim($a->getAttribute('href'));
                if ($href === '' || stripos($href, 'javascript') === 0) {
                    continue; // sub-menu toggles
                }
                $label = trim(preg_replace('/\s+/', ' ', $a->textContent));
                // nested sub-menu (TimeTable, Student Attendance ...): prefix the sub-menu name when the label does not carry it
                $sub = $this->subParentName($a, $li, $xpath);
                if ($sub !== '' && stripos($label, $sub) === false) {
                    $label = $sub . ': ' . $label;
                }

                $route = $this->matchGetRoute($href);
                if (!$route || !$route->getName() || $route->parameterNames()) {
                    continue;
                }
                $perms = $this->routePermissions($route);
                if (!$perms) {
                    continue; // no can: middleware = fail closed
                }

                $query = (string) parse_url($href, PHP_URL_QUERY);
                $key = $route->getName() . ($query !== '' ? '?' . $query : '');
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;

                if (isset(self::ITEM_STYLE[$key])) {
                    [$icon, $color] = self::ITEM_STYLE[$key];
                } else {
                    $icon = $groupIcon;
                    $color = self::COLORS[$colorIndex % count(self::COLORS)];
                }
                $colorIndex++;

                $items[] = ['key' => $key, 'label' => $label, 'icon' => $icon, 'color' => $color, 'route' => $route->getName(), 'query' => $query, 'perms' => $perms];
            }

            if ($items) {
                $groups[] = ['title' => $title, 'icon' => $groupIcon, 'items' => $items];
            }
        }

        return $groups;
    }

    // Name of the nearest nested sub-menu parent (a.has-arrow without .menu-title) between the link and the top-level li
    private function subParentName(\DOMNode $a, \DOMNode $topLi, \DOMXPath $xpath): string
    {
        $node = $a->parentNode;
        while ($node && !$node->isSameNode($topLi)) {
            if ($node->nodeName === 'li') {
                $toggle = $xpath->query('./a[contains(concat(" ", normalize-space(@class), " "), " has-arrow ")]', $node)->item(0);
                if ($toggle && $xpath->query('.//div[contains(@class, "menu-title")]', $toggle)->length === 0) {
                    return trim(preg_replace('/\s+/', ' ', $toggle->textContent));
                }
            }
            $node = $node->parentNode;
        }

        return '';
    }

    // Sidebar href -> its GET route; a URL that matches no route is not a menu page, so it is skipped
    private function matchGetRoute(string $href): ?LaravelRoute
    {
        try {
            return app('router')->getRoutes()->match(Request::create($href, 'GET'));
        } catch (HttpException $e) {
            return null; // NotFound / MethodNotAllowed
        }
    }

    // Every permission the route's own can: middleware asks for (all of them must pass)
    private function routePermissions(LaravelRoute $route): array
    {
        $perms = [];
        foreach ($route->gatherMiddleware() as $mw) {
            if (is_string($mw) && strpos($mw, 'can:') === 0) {
                $perms[] = explode(',', substr($mw, 4))[0];
            }
        }

        return array_values(array_unique($perms));
    }

    // All selectable carousel keys (validation)
    public function carouselKeys(): array
    {
        $keys = [];
        foreach ($this->menu() as $group) {
            foreach ($group['items'] as $item) {
                $keys[] = $item['key'];
            }
        }

        return $keys;
    }

    // Saved selection or defaults (column NULL / key missing)
    public function selection(): array
    {
        $saved = SiteSetting::current()->dashboard_shortcuts;

        return [
            'carousel' => is_array($saved) && isset($saved['carousel']) && is_array($saved['carousel']) ? $saved['carousel'] : self::DEFAULT_CAROUSEL,
            'chips'    => is_array($saved) && isset($saved['chips']) && is_array($saved['chips']) ? $saved['chips'] : self::DEFAULT_CHIPS,
        ];
    }

    // Carousel items for this user: selected, in menu order, every permission of the route allowed
    public function carouselFor(User $user): array
    {
        $selected = $this->selection()['carousel'];
        $out = [];
        foreach ($this->menu() as $group) {
            foreach ($group['items'] as $item) {
                if (!in_array($item['key'], $selected, true)) {
                    continue;
                }
                foreach ($item['perms'] as $perm) {
                    if (!$user->can($perm)) {
                        continue 2;
                    }
                }
                $out[] = $item + ['url' => route($item['route'], $item['query'] !== '' ? $this->queryArray($item['query']) : [])];
            }
        }

        return $out;
    }

    // Chips for this user: selected, registry order, permission allowed; the count query runs only for these
    public function chipsFor(User $user): array
    {
        $selected = $this->selection()['chips'];
        $out = [];
        foreach (self::CHIPS as $key => $chip) {
            if (!in_array($key, $selected, true) || !$user->can($chip['can'])) {
                continue;
            }
            $out[] = [
                'key'   => $key,
                'label' => $chip['label'],
                'icon'  => $chip['icon'],
                'url'   => route($chip['route'], $chip['params']),
                'value' => $this->chipValue($key),
            ];
        }

        return $out;
    }

    // Count query per chip (same rules as the admin dashboard cards)
    private function chipValue(string $key): string
    {
        switch ($key) {
            case 'current_session':
                $session = AcademicYear::where('is_current', 1)->first(['name']);
                return $session ? $session->name : '-';
            case 'active_students':
                return number_format(User::role('student')->where('status', 1)
                    ->whereHas('studentProfile', fn($q) => $q->where('status', Student::STATUS_ACTIVE))->count());
            case 'total_staff':
                $total = 0;
                foreach (['teacher', 'receptionist', 'accountant', 'librarian'] as $role) {
                    $total += User::role($role)->where('status', 1)->whereHas($role)->count();
                }
                return number_format($total);
            case 'classes':
                return number_format(SchoolClass::where('status', 1)->count());
            case 'present_today':
                return number_format(Attendance::whereHas('enrollment.student', function ($query) {
                    $query->where('status', Student::STATUS_ACTIVE)->whereHas('user', function ($q) {
                        $q->role('student')->where('status', 1);
                    });
                })->whereDate('attendance_date', today())->where('status', Attendance::STATUS_PRESENT)->count());
            case 'pending_admissions':
                return number_format(Student::where('status', Student::STATUS_PENDING)->count());
        }

        return '-';
    }

    private function queryArray(string $query): array
    {
        parse_str($query, $arr);

        return $arr;
    }
}
