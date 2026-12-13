# Domain: Finance

Orders, payments (Nepal gateways + manual), invoices, payouts and financial rules controlled by central admin. Money operations run in DB transactions.

Boundary rules: domain logic lives here (models/services/actions as phases add them); controllers stay thin and call domain services; cross-domain access goes through services, not direct table writes. Form Requests validate input, Policies authorize, transactions wrap critical operations, audit logs record sensitive actions.
