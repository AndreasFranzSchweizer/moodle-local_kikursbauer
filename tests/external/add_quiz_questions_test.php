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
 * Tests for add_quiz_questions (GIFT and Moodle XML).
 *
 * @package    local_kikursbauer
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_kikursbauer\external\add_quiz_questions
 */
final class add_quiz_questions_test extends \externallib_advanced_testcase {

    /** @var string Moodle XML with an essay in parts a/b/c, multichoice, shortanswer and numerical. */
    const XML = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<quiz>
  <question type="category"><category><text>$course$/top/Ignored</text></category></question>
  <question type="essay">
    <name><text>Aufgabe 1</text></name>
    <questiontext format="html"><text><![CDATA[<p>a) Nennen Sie … (2 P)</p><p>b) Erläutern Sie … (3 P)</p><p>c) Berechnen Sie … (3 P)</p>]]></text></questiontext>
    <defaultgrade>8</defaultgrade>
    <responseformat>editor</responseformat>
    <responserequired>1</responserequired>
    <responsefieldlines>15</responsefieldlines>
    <attachments>0</attachments>
    <attachmentsrequired>0</attachmentsrequired>
    <graderinfo format="html"><text><![CDATA[<p>a) 2 P: … b) 3 P: … c) 3 P: …</p>]]></text></graderinfo>
    <responsetemplate format="html"><text><![CDATA[<p>a)</p><p>b)</p><p>c)</p>]]></text></responsetemplate>
  </question>
  <question type="multichoice">
    <name><text>MC</text></name>
    <questiontext format="html"><text>Nennen Sie die richtige Antwort.</text></questiontext>
    <defaultgrade>2</defaultgrade>
    <single>true</single>
    <shuffleanswers>true</shuffleanswers>
    <answernumbering>abc</answernumbering>
    <answer fraction="100"><text>richtig</text></answer>
    <answer fraction="0"><text>falsch</text></answer>
  </question>
  <question type="shortanswer">
    <name><text>Kurz</text></name>
    <questiontext format="html"><text>Nennen Sie das Kürzel.</text></questiontext>
    <defaultgrade>1</defaultgrade>
    <answer fraction="100"><text>RCD</text></answer>
  </question>
  <question type="numerical">
    <name><text>Zahl</text></name>
    <questiontext format="html"><text>Berechnen Sie 3 * 4.</text></questiontext>
    <defaultgrade>1.5</defaultgrade>
    <answer fraction="100"><text>12</text><tolerance>0.1</tolerance></answer>
  </question>
</quiz>
XML;

    /**
     * Creates a course with a quiz in a category where the admin may create courses.
     *
     * @return array [$quiz, $cm]
     */
    protected function make_quiz(): array {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id, 'sumgrades' => 0]);
        return [$quiz, get_coursemodule_from_instance('quiz', $quiz->id)];
    }

    /**
     * Returns the slots of the quiz with question type and points.
     *
     * @param int $quizid
     * @return array
     */
    protected function slots(int $quizid): array {
        $structure = \mod_quiz\quiz_settings::create($quizid)->get_structure();
        $result = [];
        foreach ($structure->get_slots() as $slot) {
            $question = $structure->get_question_in_slot($slot->slot);
            $result[] = [$question->qtype, (float) $slot->maxmark];
        }
        return $result;
    }

    public function test_gift_unchanged(): void {
        [$quiz, $cm] = $this->make_quiz();
        $result = add_quiz_questions::execute($cm->id, "::Q1::Nennen Sie 1+1. {=2 ~3}\n\n::Q2::Essay {}", 2.0);
        $result = \core_external\external_api::clean_returnvalue(add_quiz_questions::execute_returns(), $result);
        $this->assertSame(2, $result['count']);
        $this->assertSame([['multichoice', 2.0], ['essay', 2.0]], $this->slots($quiz->id));
    }

    public function test_xml_points_from_defaultgrade(): void {
        global $DB;
        [$quiz, $cm] = $this->make_quiz();
        // maxmark must not override the points of the XML.
        $result = add_quiz_questions::execute($cm->id, self::XML, 5.0, 'xml');
        $this->assertSame(4, $result['count']);
        $this->assertSame([['essay', 8.0], ['multichoice', 2.0], ['shortanswer', 1.0], ['numerical', 1.5]],
            $this->slots($quiz->id));
        $this->assertEquals(12.5, $DB->get_field('quiz', 'sumgrades', ['id' => $quiz->id]));

        $essay = $DB->get_record('qtype_essay_options', ['questionid' => $result['questionids'][0]], '*', MUST_EXIST);
        $this->assertStringContainsString('c) 3 P', $essay->graderinfo);
        $this->assertStringContainsString('<p>b)</p>', $essay->responsetemplate);
        $text = $DB->get_field('question', 'questiontext', ['id' => $result['questionids'][0]]);
        $this->assertStringContainsString('b) Erläutern Sie', $text);
    }

    public function test_xml_unknown_qtype_imports_nothing(): void {
        global $DB;
        [$quiz, $cm] = $this->make_quiz();
        $xml = str_replace('</quiz>', '<question type="nosuchtype"><name><text>X</text></name></question></quiz>', self::XML);
        $before = $DB->count_records('question');
        try {
            add_quiz_questions::execute($cm->id, $xml, 1.0, 'xml');
            $this->fail('Exception expected');
        } catch (\moodle_exception $e) {
            $this->assertSame('qtypenotinstalled', $e->errorcode);
            $this->assertStringContainsString('nosuchtype', $e->getMessage());
        }
        $this->assertSame($before, $DB->count_records('question'));
        $this->assertSame([], $this->slots($quiz->id));
    }

    public function test_xml_not_well_formed(): void {
        [, $cm] = $this->make_quiz();
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage('Moodle XML');
        add_quiz_questions::execute($cm->id, '<quiz><question type="essay">', 1.0, 'xml');
    }

    public function test_invalid_format(): void {
        [, $cm] = $this->make_quiz();
        $this->expectException(\invalid_parameter_exception::class);
        add_quiz_questions::execute($cm->id, self::XML, 1.0, 'aiken');
    }

    public function test_refused_with_attempts(): void {
        global $DB;
        [$quiz, $cm] = $this->make_quiz();
        add_quiz_questions::execute($cm->id, self::XML, 1.0, 'xml');
        $DB->insert_record('quiz_attempts', ['quiz' => $quiz->id, 'userid' => 2, 'attempt' => 1, 'uniqueid' => 999999,
            'layout' => '1,0', 'preview' => 0, 'state' => 'finished', 'timestart' => time(), 'timefinish' => time(),
            'timemodified' => time()]);
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('quizhasattempts', 'local_kikursbauer'));
        add_quiz_questions::execute($cm->id, self::XML, 1.0, 'xml');
    }
}
