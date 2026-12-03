<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // 1. Cache saaf karein taake nayi permissions foran reflect hon
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        // 2. Roles ensure karein (firstOrCreate: jo hai wo rehne do, jo nahi hai wo bana do)
        $roles = ['superadmin', 'admin', 'receptionist', 'accountant', 'librarian', 'teacher', 'parent', 'student', 'user'];
        foreach ($roles as $r) {
            Role::firstOrCreate(['name' => $r, 'guard_name' => 'web']);
        }

        // 3. SuperAdmin (SAB KUCH - syncPermissions purani hata kar nayi update karega)
        Role::findByName('superadmin', 'web')->syncPermissions(Permission::all());

        // Roles below use givePermissionTo (additive): grants made from the Role Permissions pages survive a re-run.
        // A seeder-intended removal needs an explicit revokePermissionTo([...]) line.

        // 4. Admin
        Role::findByName('admin', 'web')->givePermissionTo([
            'view dashboard',
            'access-academics',
            'manage-academics',
            'access-home-works',
            'manage-home-works',
            'access-class-timetable',
            'manage-class-timetable',
            'access-rooms',
            'manage-rooms',
            'access-teacher-timetable',
            'access-lessons',
            'manage-lessons',
            'access-topics',
            'manage-topics',
            'access-lesson-plans',
            'manage-lesson-plans',
            'access-copy-old-lessons',
            'manage-copy-old-lessons',
            'access-syllabus-status',
            'manage-syllabus-status',
            'access-exam-types',
            'manage-exam-types',
            'access-exams',
            'manage-exams',
            'access-exam-schedules',
            'manage-exam-schedules',
            'access-marks-grades',
            'manage-marks-grades',
            'access-marksheets',
            'manage-marksheets',
            'access-marksheet-templates',
            'manage-marksheet-templates',
            'access-skill-categories',      // web.php
            'manage-skill-categories',      // web.php
            'access-skill-assessment-areas',// web.php
            'manage-skill-assessment-areas',// web.php
            'access-skill-assessment-entry',// web.php
            'manage-skill-assessment-entry',// web.php
            'access-report-card-template',  // web.php
            'manage-report-card-template',  // web.php
            'access-print-report-card',     // web.php
            'manage-print-report-card',     // web.php
            'access-results',
            'manage-results',
            'access-site-settings',
            'manage-site-settings',
            'access-student-import',
            'manage-student-import',
            'access-student-promotion',     // front_office.php student_promotion.*
            'manage-student-promotion',     // front_office.php student_promotion.* (store, undo)
            'access-school-timing',         // web.php
            'manage-school-timing',         // web.php
            'access-students',
            'manage-students',
            'admit-students',               // web.php students.create/store/edit/update
            'access-student-categories',
            'manage-student-categories',
            'access-student-houses',
            'manage-student-houses',
            'access-teacher',
            'manage-teacher',
            'access-teacher-assignment',
            'manage-teacher-assignment',
            'access-receptionist',
            'manage-receptionist',
            'access-accountant',
            'manage-accountant',
            'access-librarian',             // web.php librarians.* (admin CRUD)
            'manage-librarian',             // web.php librarians.* (admin CRUD)
            'access-leave-setting',
            'manage-leave-setting',
            'access-leave-application',
            'manage-leave-application',
            'access-attendance',
            'manage-attendance',
            'mark-attendance',
            'access-scan-attendance',       // web.php attendance.scan*
            'access-front-office',
            'manage-front-office',
            'access-fee-structures',
            'manage-fee-structures',
            'access-fee-collections',
            'access-student-ledger',        // student_ledger.* (read-only fee statement)
            'access-fee-defaulters',        // fee_defaulters.* (overdue fees report)
            'access-fee-vouchers',          // fee_vouchers.* (vouchers list + print these)
            'access-concessions',           // concessions.* (discounts report)
            'manage-fee-collections',
            'manage-fee-due-dates',
            'give-fee-concession',
            'manage-fee-vouchers',
            'access-fee-types',
            'manage-fee-types',
            'access-bank-accounts',
            'manage-bank-accounts',
            'access-expense-categories',
            'manage-expense-categories',
            'access-expenses',
            'manage-expenses',
            'access-salary-slips',
            'manage-salary-slips',
            'access-finance-report',
            'access-staff-attendance',
            'manage-staff-attendance',
            'mark-staff-attendance',
            'access-discount-policies',
            'manage-discount-policies',
            'access-fine-policies',
            'manage-fine-policies',
            'access-billing-settings',
            'manage-billing-settings',
            'access-fee-assignments',
            'manage-fee-assignments',
            'access-book-categories',
            'manage-book-categories',
            'access-books',
            'manage-books',
            'access-library-settings',
            'manage-library-settings',
            'access-id-card-templates',
            'manage-id-card-templates',
            'access-staff-id-card-templates',
            'manage-staff-id-card-templates',
            'access-id-card-design-1',      // ID card designs (student + staff templates)
            'access-id-card-design-2',
            'access-id-card-design-3',
            'access-certificates',          // certificates (issue, list, print)
            'manage-certificates',
            'access-library-members',
            'manage-library-members',
            'access-book-issues',
            'manage-book-issues',
            'view roles',
            'add roles',
            'edit roles',
            'delete roles',
            'access-notifications',         // header bell (notifications.*)
            'access-dashboard-birthdays',
            'access-dashboard-birthdays-students',
        ]);

        // 5. Receptionist
        Role::findByName('receptionist', 'web')->givePermissionTo([
            'view dashboard',
            'access-academics',
            'access-class-timetable',
            'access-rooms',
            'manage-rooms',
            'access-teacher-timetable',
            // Receptionist pages use none of these (extra admin modules removed from defaults):
            // 'access-lessons',
            // 'access-topics',
            // 'access-lesson-plans',
            // 'access-copy-old-lessons',
            // 'access-syllabus-status',
            // 'access-exam-types',
            // 'access-exams',
            'access-exam-schedules',
            // 'access-marks-grades',
            'access-marksheets',
            'access-marksheet-templates',
            'manage-marksheet-templates',
            // 'access-skill-categories',       // web.php
            // 'access-skill-assessment-areas', // web.php
            // 'access-skill-assessment-entry', // web.php
            // 'access-report-card-template',   // web.php
            'access-print-report-card',      // web.php
            'access-results',
            // 'access-site-settings',
            'access-school-timing',             // web.php
            'access-id-card-templates',
            // 'manage-id-card-templates',      // sidebar only prints ID cards, no design
            'access-staff-id-card-templates',
            'access-id-card-design-1',          // print dropdown only lists designs the user holds
            'access-certificates',              // front desk issues certificates
            'manage-certificates',
            'access-teacher',
            // 'access-teacher',   // duplicate removed (T348)
            'access-teacher-assignment',
            // 'access-accountant',
            'access-students',
            'admit-students',               // web.php students.create/store/edit/update
            'access-student-categories',
            'access-student-houses',
            'access-attendance',
            'access-scan-attendance',       // web.php attendance.scan* (gate: student + staff)
            'access-leave-application',
            'access-front-office',
            'access-student-ledger',        // student_ledger.* (read-only fee statement; no collect/receipt links without their own permission)
            'access-fee-defaulters',        // fee_defaulters.* (overdue fees report; Collect Fee link needs access-fee-collections)
            'access-fee-vouchers',          // fee_vouchers.* (vouchers list + print these)
            // Fee + finance permissions receptionist se hata di (08-10-2026)
            // T354: receptionist collects fees (same as accountant: collect, receipt, voucher print, report, due date). No fee structure / types / billing / expenses.
            'access-fee-collections',       // fees.collect.index / show / receipt
            'manage-fee-collections',       // fees.collect.pay / bulk_pay / report
            'manage-fee-due-dates',         // fees.collect.extend_due_date
            'give-fee-concession',          // Collect Fees: concession + Keep as monthly fee
            'manage-fee-vouchers',          // fees.voucher.* generate / print / cancel
            'access-staff-attendance',
            'mark-staff-attendance',
            'access-my-salary-slips',       // web.php my.salary_slips.*
            'access-my-attendance',         // web.php my.attendance.index
            'access-profile',               // web.php staff_profile.* (own profile)
            'manage-print-report-card',     // web.php print_report_card.generate
            'access-notifications',         // header bell (notifications.*)
            'access-dashboard-birthdays',
            'access-dashboard-birthdays-students',

        ]);

        // 6. Accountant
        Role::findByName('accountant', 'web')->givePermissionTo([
            'view dashboard',
            'access-receptionist',
            'access-teacher',
            'access-students',
            // Accountant pages use none of these (extra admin modules removed from defaults):
            // 'access-student-categories',
            // 'access-student-houses',
            'access-attendance',
            // 'access-class-timetable',
            // 'access-lessons',
            // 'access-topics',
            // 'access-lesson-plans',
            // 'access-copy-old-lessons',
            // 'access-syllabus-status',
            // 'access-exam-types',
            // 'access-exams',
            // 'access-exam-schedules',
            // 'access-marks-grades',
            // 'access-marksheets',
            // 'access-marksheet-templates',
            // 'access-skill-categories',          // web.php
            // 'access-skill-assessment-areas',    // web.php
            // 'access-skill-assessment-entry',    // web.php
            // 'access-report-card-template',      // web.php
            // 'access-print-report-card',         // web.php
            // 'access-results',
            // 'access-site-settings',
            // 'access-school-timing',             // web.php
            // 'access-id-card-templates',
            // 'access-staff-id-card-templates',
            'access-leave-application',
            'access-fee-structures',
            'access-fee-collections',
            'access-student-ledger',        // student_ledger.* (read-only fee statement)
            'access-fee-defaulters',        // fee_defaulters.* (overdue fees report)
            'access-fee-vouchers',          // fee_vouchers.* (vouchers list + print these)
            'access-concessions',           // concessions.* (discounts report)
            'access-fee-types',
            'access-bank-accounts',
            'access-expense-categories',
            'access-expenses',
            'access-salary-slips',
            'access-staff-attendance',
            'access-discount-policies',
            'access-fine-policies',
            'access-my-salary-slips',       // web.php my.salary_slips.*
            'access-my-attendance',         // web.php my.attendance.index
            'access-profile',               // web.php staff_profile.* (own profile)
            'manage-fee-collections',       // fees.collect pay / report
            'manage-fee-due-dates',         // fees.collect.extend_due_date
            'give-fee-concession',          // Collect Fees: concession + Keep as monthly fee
            'manage-fee-vouchers',          // fees.voucher.* generate / print / cancel
            'manage-salary-slips',          // salary_slips generate / pay
            'manage-expenses',              // expenses add / pay
            'access-finance-report',        // finance_report.index
            'access-notifications',         // header bell (notifications.*)
            'access-dashboard-birthdays',   // staff birthdays only (no student permission)

        ]);

        // 6b. Librarian (portal sidebar: library + own attendance/leave/salary)
        Role::findByName('librarian', 'web')->givePermissionTo([
            'view dashboard',
            'access-book-categories',
            'manage-book-categories',
            'access-books',
            'manage-books',
            'access-book-issues',
            'manage-book-issues',
            'access-library-members',
            'manage-library-members',
            'access-library-settings',
            'manage-library-settings',
            'access-leave-application',
            'access-my-salary-slips',       // web.php my.salary_slips.*
            'access-my-attendance',         // web.php my.attendance.index
            'access-profile',               // web.php staff_profile.* (own profile)
            'access-notifications',         // header bell (notifications.*)
            'access-dashboard-birthdays',   // staff birthdays only (no student permission)
        ]);

        // 7. Teacher
        Role::findByName('teacher', 'web')->givePermissionTo([
            'view dashboard',
            'access-students',
            // 'access-student-categories',    // teacher pages do not use
            // 'access-student-houses',        // teacher pages do not use
            'access-attendance',
            'mark-attendance',
            'access-scan-attendance',       // web.php attendance.scan* (own class students only, controller scope)
            'access-my-salary-slips',       // web.php Only for Teacher this permission.
            'access-my-attendance',         // web.php my.attendance.index
            'access-profile',               // web.php staff_profile.* (own profile)
            'access-home-works',
            'manage-home-works',
            'access-class-timetable',
            'access-my-timetable',          // web.php Teacher view only permission
            // Teacher uses own portal routes (teacher.lesson_plan.*, teacher.exam_schedule.*); admin ones removed from defaults:
            // 'access-lessons',
            // 'manage-lessons',
            // 'access-topics',
            // 'manage-topics',
            // 'access-lesson-plans',
            'access-my-lesson-plan',        // web.php Teacher view only permission
            // 'access-copy-old-lessons',
            'access-my-syllabus-status',    // web.php Teacher view only permission
            // 'access-exam-types',
            // 'access-exams',
            // 'access-exam-schedules',
            'access-my-exam-schedule',          // web.php Teacher k liye permission only
            // 'access-marks-grades',
            'access-marksheets',
            'manage-marksheets',            // marks save (controller still checks class_timetables)
            // 'access-marksheet-templates',
            'access-results',
            'access-leave-application',
            'view school-notices',
            'access-notifications',         // header bell (notifications.*)
            'access-dashboard-birthdays',
            'access-dashboard-birthdays-students', // own class teacher + timetable sections only (DashboardBirthdaysService)
        ]);

        // 8. Parent
        Role::findByName('parent', 'web')->givePermissionTo([
            'view dashboard',
            'access-parent-timetable', // parent portal: selected child's class timetable (read-only)
            'access-parent-homework',  // parent portal: selected child's homework (read-only)
            'access-parent-results',   // parent portal: selected child's results (read-only)
            'access-parent-students',  // parent portal: selected child's dashboard / details (read-only)
            'access-parent-fees',      // parent portal: selected child's fee vouchers + ledger (read-only)
            'access-profile',          // parent portal: own profile
            'access-notifications',    // header bell (notifications.*)
        ]);

        // 9. Student
        Role::findByName('student', 'web')->givePermissionTo([
            'view dashboard',
            'access-student-academics',   // student portal only (admin access-academics removed)
            'access-student-attendance',  // student portal only (admin access-attendance removed)
            'access-profile',     // Nayi permission
            'access-student-timetable', // student portal: own class timetable (read-only)
            'access-assignments',  // Nayi permission
            'access-student-homework', // student portal: own class homework (read-only)
            'access-student-fees',     // student portal: own fee vouchers + ledger (read-only)
            'access-notifications'    // header bell (notifications.*)
        ]);

        // 10. User (Default)
        Role::findByName('user', 'web')->givePermissionTo(['view dashboard']);
    }
}
