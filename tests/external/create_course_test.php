<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_kikursbauer\external;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/webservice/tests/helpers.php');

/**
 * Tests for create_course (enrolment of the creator).
 *
 * @package    local_kikursbauer
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_kikursbauer\external\create_course
 */
final class create_course_test extends \externallib_advanced_testcase {

    /**
     * Creates a course through the external function and returns its id.
     *
     * @param int $categoryid
     * @param string $shortname
     * @return int
     */
    private function create(int $categoryid, string $shortname): int {
        $result = create_course::execute($categoryid, 'Test ' . $shortname, $shortname);
        $result = \core_external\external_api::clean_returnvalue(create_course::execute_returns(), $result);
        return $result['courseid'];
    }

    /**
     * A site administrator is enrolled as teacher, so the course shows up in enrol_get_my_courses().
     */
    public function test_admin_is_enrolled(): void {
        global $CFG, $USER;
        $this->resetAfterTest();
        $this->setAdminUser();
        $category = $this->getDataGenerator()->create_category();

        $courseid = $this->create($category->id, 'KBADMIN');

        $context = \context_course::instance($courseid);
        $this->assertTrue(is_enrolled($context, $USER->id, '', true));
        $this->assertTrue(user_has_role_assignment($USER->id, $CFG->creatornewroleid, $context->id));
        $this->assertArrayHasKey($courseid, enrol_get_my_courses());
    }

    /**
     * A course creator is enrolled once with the creator role.
     */
    public function test_course_creator_is_enrolled(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $category = $this->getDataGenerator()->create_category();
        $user = $this->getDataGenerator()->create_user();
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'coursecreator']);
        role_assign($roleid, $user->id, \context_coursecat::instance($category->id));
        $this->setUser($user);
        $this->assignUserCapability('local/kikursbauer:use', \context_system::instance()->id);

        $courseid = $this->create($category->id, 'KBCREATOR');

        $context = \context_course::instance($courseid);
        $this->assertTrue(is_enrolled($context, $user->id, '', true));
        $this->assertTrue(user_has_role_assignment($user->id, $CFG->creatornewroleid, $context->id));
        $this->assertEquals(1, $DB->count_records('user_enrolments', ['userid' => $user->id]));
    }
}
