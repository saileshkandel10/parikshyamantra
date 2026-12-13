# Domain: QuestionBank

Questions, options, categories/tags and versioning. Editing a question creates a new version; past attempts keep their snapshot.

Boundary rules: domain logic lives here (models/services/actions as phases add them); controllers stay thin and call domain services; cross-domain access goes through services, not direct table writes. Form Requests validate input, Policies authorize, transactions wrap critical operations, audit logs record sensitive actions.
