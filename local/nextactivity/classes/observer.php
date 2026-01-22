<?php

class local_nextactivity_observer {
    
    /**
     * Handle lesson edit page buttons
     */
    public static function lesson_edit_buttons($event) {
        global $PAGE, $DB;
        
        // Check if we're in lesson edit page
        if ($PAGE->pagetype == 'mod-lesson-edit') {
            // Add our custom jump option
            $lessonid = $event->other['lessonid'];
            $lesson = $DB->get_record('lesson', array('id' => $lessonid));
            
            if ($lesson) {
                // Add next activity option to jump list
                $jumpoptions = $event->other['jumpoptions'];
                $jumpoptions[LESSON_NEXTACTIVITY] = get_string('nextactivity', 'local_nextactivity');
                
                // Modify the event data
                $event->other['jumpoptions'] = $jumpoptions;
            }
        }
    }
    
    /**
     * Handle when lesson ends
     */
    public static function lesson_ended($event) {
        // Handle redirect to next activity if needed
        // You can implement auto-redirect logic here
    }

    /**
     * Handle course module viewed (lesson).
     * Currently no-op, placeholder to ensure plugin is loaded in lesson context.
     */
    public static function lesson_viewed($event) {
        // No action required; ensures plugin code is loaded on view.
        return true;
    }
}