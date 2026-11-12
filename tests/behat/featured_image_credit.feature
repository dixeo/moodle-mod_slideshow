@mod @mod_slideshow
Feature: Credit line under a slide's featured image
  In order to know who made a slide's picture and under which licence
  As a learner
  I need to see the credit line under the featured image

  Background:
    Given the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "users" exist:
      | username | firstname | lastname |
      | student1 | Sam       | Student  |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student1 | C1     | student |
    And the following "activities" exist:
      | activity  | name       | course | idnumber |
      | slideshow | Plant life | C1     | slides1  |
    And the slideshow "slides1" has a slide "Leaves" with a featured image credited "Photo: <a href='https://example.org/leaf'>Green leaf</a> by Jane, <a href='https://creativecommons.org/licenses/by/4.0/'>CC BY 4.0</a> (via Openverse)"

  Scenario: A learner sees the credit line with working links
    When I am on the "Plant life" "slideshow activity" page logged in as "student1"
    Then I should see "by Jane" in the ".slideshow-image-credit" "css_element"
    And "Green leaf" "link" should exist in the ".slideshow-image-credit" "css_element"
    And "CC BY 4.0" "link" should exist in the ".slideshow-image-credit" "css_element"
