# Domain: Examination

Exam definitions, schedules, attempts, marking and results. Correct answers are never exposed during active attempts; historical results are snapshotted and never change when questions are edited.

Boundary rules: domain logic lives here (models/services/actions as phases add them); controllers stay thin and call domain services; cross-domain access goes through services, not direct table writes. Form Requests validate input, Policies authorize, transactions wrap critical operations, audit logs record sensitive actions.
