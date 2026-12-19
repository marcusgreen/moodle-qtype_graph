@qtype @qtype_graph
Feature: Preview a graph question
  As a teacher
  In order to check my graph questions work
  I need to preview them and answer with the coordinate table

  Background:
    Given the following "users" exist:
      | username |
      | teacher  |
    And the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "activities" exist:
      | activity | name    | course | idnumber |
      | qbank    | Qbank 1 | C1     | qbank1   |
    And the following "course enrolments" exist:
      | user    | course | role           |
      | teacher | C1     | editingteacher |
    And the following "question categories" exist:
      | contextlevel    | reference | name           |
      | Activity module | qbank1    | Test questions |
    And the following "questions" exist:
      | questioncategory | qtype | name             | template  |
      | Test questions   | graph | graph-twopoints  | twopoints |

  @javascript
  Scenario: Answer a graph question using the coordinate table
    When I am on the "graph-twopoints" "core_question > preview" page logged in as teacher
    And I set the following fields to these values:
      | How questions behave | Immediate feedback |
    And I press "Save preview options and start again"
    Then "svg.qtype_graph-svg" "css_element" should exist
    And I click on "Enter coordinates as numbers" "text"
    And I set the field "A x" to "1"
    And I set the field "A y" to "-1"
    And I set the field "B x" to "3"
    And I set the field "B y" to "3"
    And I press "Check"
    Then I should see "Your answer is correct."

  @javascript
  Scenario: Answer a graph question with the keyboard
    When I am on the "graph-twopoints" "core_question > preview" page logged in as teacher
    And I set the following fields to these values:
      | How questions behave | Immediate feedback |
    And I press "Save preview options and start again"
    # Points without a start position sit in the tray; Enter places them at the centre (0, 0).
    And I press key "13" in "[data-key='a:0']" "css_element"
    And I click on "Enter coordinates as numbers" "text"
    Then the field "A x" matches value "0"
    And the field "A y" matches value "0"
