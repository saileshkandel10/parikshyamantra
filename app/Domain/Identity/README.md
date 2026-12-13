# Domain: Identity

Users, authentication, roles/permissions (Spatie), teacher verification, institution membership. Owns who can act; other domains ask Identity, never duplicate user logic.

Boundary rules: domain logic lives here (models/services/actions as phases add them); controllers stay thin and call domain services; cross-domain access goes through services, not direct table writes. Form Requests validate input, Policies authorize, transactions wrap critical operations, audit logs record sensitive actions.
