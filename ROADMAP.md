# Roadmap

Ideas for making it easier for inexperienced editors to submit changes. Ordered by expected impact.
Items marked **(start here)** are small and give the most value.

## High impact

### 1. Explain what happens after saving **(start here)** — DONE
With only an "Uppdatera revision" button, a beginner cannot tell whether the suggestion has been sent.
Add a clear notice at the top of the edit screen, e.g. "You are suggesting changes. Nothing is published
until an editor approves it. Click *Submit* when you are done." Replace Revisionary jargon such as the
status "Inte inlämnad Revidering" with plain language (filter or CSS).

- Needs: a look at the actual submit flow, which has not been tested yet.

### 2. Make "Submit" the one obvious action — DONE
Today there is one button for saving and one for submitting, so it is easy to save and think you are done.

- Show a yellow "You have unsent changes" bar on the front-end page together with "Fortsätt på ditt förslag".
- Show a confirmation after submitting.
- Needs: review of the submit flow, and of how the approver sees the revision.

### 3. Remove fields editors should not touch **(start here)**
Walk through each module type, especially Manual Input and Inlay List, and hide appearance settings
such as background stripe, top spacing and module ID. Can be done with the
`revisionary_modularity_hidden_metaboxes` filter. Fewer ways to break something.

## Medium impact

### 4. "Back to the page" link in admin **(start here)** — DONE
With the admin bar and side menu hidden there is no visible way back to the site except the browser's back
button. Add a small link at the top of the admin screens, e.g. to the page the revision belongs to.

### 5. Make the pencil discoverable
The pencil is only an icon and is only found by people who know it exists. Options: a short one-time hint
("Hover a module and click the pencil"), or a small help link. The yellow page notice already does part of this.

### 6. No pencil on spacer modules — DONE
Spacer modules add nothing for an editor and only create noise (overlapping pencils). One line with the
`revisionary_modularity_show_module_pencil` filter.

### 7. Preview your own revision — DONE
Add a clear "Preview" button so editors can see the result on the real page before submitting.
Revisionary has a preview, but it is hard to find.

## Cautions

- Do not hide too much. If an editor is unsure what a field does, a short help text is better than hiding it.
- Items 1 and 2 depend on the submit and approval flow, which has not been tested yet; look at that first.
