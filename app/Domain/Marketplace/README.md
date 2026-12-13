# Domain: Marketplace

Teacher/institution offerings, enrolment, pricing presentation and marketplace rules set by central admin.

Boundary rules: domain logic lives here (models/services/actions as phases add them); controllers stay thin and call domain services; cross-domain access goes through services, not direct table writes. Form Requests validate input, Policies authorize, transactions wrap critical operations, audit logs record sensitive actions.
