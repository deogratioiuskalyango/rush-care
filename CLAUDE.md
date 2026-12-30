@AGENTS.md

## Claude Code specifics

- Use the task list for the current phase's tasks.
- For long phases, use subagents for independent work (e.g. one writes `src/Domain` tests while another builds a screen). Review their diffs before committing.
- After each phase, run `ponytail-review` (or a review subagent) on the phase diff before the exit gate.
- UI work: run `impeccable shape` before a new screen and `impeccable audit` after. Look at the screen in the browser pane at 390 px and 1440 px.
- If a session stops mid-build, the next one starts with "Continue the build from docs/PHASES.md". The ticks, working notes and gate log carry the state.
