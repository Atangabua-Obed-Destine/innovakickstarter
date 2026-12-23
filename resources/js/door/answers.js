/* What the application steps send, kept apart from the page so it can be tested. */

/** Where to show the server's message: goals come back as "goals.0", the length under two names. */
export const lengthFields = (key) => {
    const name = key.split('.')[0];
    return name === 'duration_type' ? 'predefined_duration_months' : name;
};

/** Turn the form's answers into the server's words. `type` is how they join. */
export function payload(form, step, type) {
    if (step === 'details') {
        const length = form.get('length');
        form.delete('length');
        form.set('duration_type', length === 'custom' ? 'custom' : 'predefined');
        if (length && length !== 'custom') form.set('predefined_duration_months', length);
        if (length !== 'custom') { form.delete('start_date'); form.delete('end_date'); }
        // Questions of the other ways to join are hidden, not gone.
        if (type !== 'academic') { form.delete('academic_level'); form.delete('student_id'); }
        const letter = form.get('internship_letter');
        if (!letter || (typeof letter === 'object' && !letter.size)) form.delete('internship_letter');
    }
    if (step === 'goals') {
        const goals = form.getAll('goals[]');
        if (goals.length === 1) form.set('primary_goal', goals[0]);
        if (form.get('exploring') && !form.get('goal_timeline')) form.set('goal_timeline', 'exploring');
    }
    return form;
}
