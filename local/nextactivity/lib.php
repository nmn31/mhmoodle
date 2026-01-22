<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Local plugin for adding "Next Activity" option to Lesson module
 *
 * @package    local_nextactivity
 * @copyright  2024
 * @license    http://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

// Define constant for Next Activity jump
if (!defined('LESSON_NEXTACTIVITY')) {
    define('LESSON_NEXTACTIVITY', -100);
}

/**
 * Get the name of the NEXT activity in the course (not current)
 *
 * @param object $lesson The lesson instance
 * @return string|false Returns NEXT activity name or false
 */
function local_nextactivity_get_next_activity_name($lesson) {
    global $DB, $USER, $PAGE;
    
    try {
        $courseid = $lesson->properties->course;
        if (!$courseid) {
            return false;
        }
        
        $lessoninstanceid = $lesson->properties->id;
        
        // Get the course module id for this lesson
        $lessonmoduleid = $DB->get_field('modules', 'id', array('name' => 'lesson'));
        if (!$lessonmoduleid) {
            return false;
        }
        
        // Try to get cmid from PAGE context first (more reliable in editpage.php)
        $current_cmid = null;
        if (isset($PAGE->cm->id) && $PAGE->cm->id) {
            $current_cmid = $PAGE->cm->id;
        } else {
            // Fallback: Get current lesson's cmid from database
            $current_cmid = $DB->get_field('course_modules', 'id', 
                array('module' => $lessonmoduleid,
                      'instance' => $lessoninstanceid,
                      'course' => $courseid));
        }
        
        if (!$current_cmid) {
            return false;
        }
        
        $course = $DB->get_record('course', array('id' => $courseid));
        if (!$course) {
            return false;
        }
        
        // Use get_fast_modinfo with current user context
        $modinfo = get_fast_modinfo($course, $USER->id);
        if (!$modinfo) {
            return false;
        }
        
        $modules = $modinfo->get_cms();
        if (empty($modules)) {
            return false;
        }
        
        // Build ordered list of all visible modules from all sections
        $allmoduleids = array();
        $sectioninfos = $modinfo->get_section_info_all();
        
        // Sort sections by section number to maintain course order
        $sorted_sections = array();
        foreach ($sectioninfos as $sectioninfo) {
            $sectionnum = $sectioninfo->section;
            if ($sectionnum >= 0) {
                $sorted_sections[$sectionnum] = $sectioninfo;
            }
        }
        ksort($sorted_sections);
        
        // Build ordered list of all visible modules
        foreach ($sorted_sections as $sectionnum => $sectioninfo) {
            try {
                $sectionobj = $modinfo->get_section_info($sectionnum);
                if (!$sectionobj) {
                    continue;
                }
                
                // Get modules in their sequence order for this section
                $sectionmodules = $sectionobj->get_sequence_cm_infos();
                if (empty($sectionmodules)) {
                    continue;
                }
                
                foreach ($sectionmodules as $mod) {
                    // Only include visible activities with URLs (not labels, folders, resources)
                    if ($mod && isset($mod->uservisible) && $mod->uservisible && 
                        !$mod->is_stealth() && !empty($mod->url) && 
                        isset($mod->modname) && $mod->modname != 'label' &&
                        $mod->modname != 'folder' && $mod->modname != 'resource') {
                        $allmoduleids[] = $mod->id;
                    }
                }
            } catch (Exception $e) {
                continue;
            }
        }
        
        if (empty($allmoduleids)) {
            return false;
        }
        
        // Find current lesson position in the sequence
        $currentposition = array_search($current_cmid, $allmoduleids);
        
        // Verify we found current lesson and there's a next activity
        if ($currentposition === false) {
            return false; // Current lesson not found in sequence
        }
        
        // Get NEXT activity (current position + 1) - THIS IS THE KEY!
        if ($currentposition < (count($allmoduleids) - 1)) {
            $nextposition = $currentposition + 1;
            $nextmodid = $allmoduleids[$nextposition]; // NEXT position, not current
            
            if (isset($modules[$nextmodid])) {
                $nextmod = $modules[$nextmodid];
                if ($nextmod && isset($nextmod->name)) {
                    $nextname = $nextmod->get_formatted_name();
                    
                    // Verify it's different from current
                    if (isset($modules[$current_cmid])) {
                        $currentmod = $modules[$current_cmid];
                        $currentname = $currentmod ? $currentmod->get_formatted_name() : '';
                        if ($nextname == $currentname) {
                            return false; // Same name, skip
                        }
                    }
                    
                    // Return NEXT activity name (e.g., "Panda one" if current is "Panda")
                    return $nextname;
                }
            }
        }
    } catch (Exception $e) {
        error_log("NextActivity Error: " . $e->getMessage());
        return false;
    }
    
    return false;
}

/**
 * Callback used by lesson to allow plugins to alter jump options.
 *
 * @param array $jump
 * @param object $lesson
 * @return array
 */
function local_nextactivity_lesson_jump_options($jump, $lesson) {
    return local_nextactivity_add_jump_option($jump, $lesson);
}

/**
 * Add next activity option to jump array
 *
 * @param array $jump The jump options array
 * @param object $lesson The lesson instance
 * @return array Modified jump options array
 */
function local_nextactivity_add_jump_option($jump, $lesson) {
    // Make sure constant is defined
    if (!defined('LESSON_NEXTACTIVITY')) {
        define('LESSON_NEXTACTIVITY', -100);
    }
    
    // Always add the option, even if next activity not found
    // Get next activity name to display dynamically
    $nextactivityname = false;
    try {
        $nextactivityname = local_nextactivity_get_next_activity_name($lesson);
    } catch (Exception $e) {
        // Silently fail
    }
    
    // Always add the "Next activity" option
    if ($nextactivityname && !empty($nextactivityname)) {
        $jump[LESSON_NEXTACTIVITY] = get_string("nextactivity", "local_nextactivity") . ": " . $nextactivityname;
    } else {
        // Still add the option even if name not found
        $jump[LESSON_NEXTACTIVITY] = get_string("nextactivity", "local_nextactivity");
    }
    
    return $jump;
}

/**
 * Handle redirect to next activity
 *
 * @param int $pageid The page id (should be LESSON_NEXTACTIVITY)
 * @param object $cm The course module
 * @param object $course The course object
 */
function local_nextactivity_handle_redirect($pageid, $cm, $course) {
    global $USER;
    
    // Check if this is LESSON_NEXTACTIVITY
    if (defined('LESSON_NEXTACTIVITY') && $pageid == LESSON_NEXTACTIVITY) {
        $modinfo = get_fast_modinfo($course, $USER->id);
        $modules = $modinfo->get_cms();
        
        // Get all sections and their sequences
        $allmoduleids = array();
        $sectioninfos = $modinfo->get_section_info_all();
        
        // Sort sections by section number
        $sorted_sections = array();
        foreach ($sectioninfos as $sectioninfo) {
            $sectionnum = $sectioninfo->section;
            if ($sectionnum >= 0) {
                $sorted_sections[$sectionnum] = $sectioninfo;
            }
        }
        ksort($sorted_sections);
        
        foreach ($sorted_sections as $sectionnum => $sectioninfo) {
            try {
                // Get modules in sequence for this section
                $sectionobj = $modinfo->get_section_info($sectionnum);
                if (!$sectionobj) {
                    continue;
                }
                
                $sectionmodules = $sectionobj->get_sequence_cm_infos();
                if (empty($sectionmodules)) {
                    continue;
                }
                
                foreach ($sectionmodules as $mod) {
                    if ($mod->uservisible && !$mod->is_stealth() && !empty($mod->url) && 
                        $mod->modname != 'label' && $mod->modname != 'folder' && 
                        $mod->modname != 'resource') {
                        $allmoduleids[] = $mod->id;
                    }
                }
            } catch (Exception $e) {
                continue;
            }
        }
        
        // Find current lesson position
        $currentposition = array_search($cm->id, $allmoduleids);
        
        // Get NEXT activity (position + 1)
        if ($currentposition !== false && $currentposition < (count($allmoduleids) - 1)) {
            $nextmodid = $allmoduleids[$currentposition + 1]; // NEXT activity
            if (isset($modules[$nextmodid])) {
                $nextmod = $modules[$nextmodid];
                redirect(new moodle_url($nextmod->url));
                exit; // Important: exit after redirect
            }
        }
        
        // No next activity, redirect to course page
        redirect(new moodle_url('/course/view.php', array('id' => $course->id)));
        exit; // Important: exit after redirect
    }
}
