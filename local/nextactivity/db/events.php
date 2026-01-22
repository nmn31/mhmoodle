<?php

defined('MOODLE_INTERNAL') || die();

$observers = array(
    array(
        'eventname' => 'mod_lesson\event\edit_page_action_buttons',
        'callback' => 'local_nextactivity_observer::lesson_edit_buttons',
        'includefile' => '/local/nextactivity/lib.php',
    ),
    array(
        'eventname' => 'mod_lesson\event\lesson_ended',
        'callback' => 'local_nextactivity_observer::lesson_ended',
        'includefile' => '/local/nextactivity/lib.php',
    ),
    array(
        'eventname' => '\mod_lesson\event\course_module_viewed',
        'callback' => 'local_nextactivity_observer::lesson_viewed',
        'includefile' => '/local/nextactivity/lib.php',
    ),
);