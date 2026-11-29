# Core beta.40 local candidate

Merge trusted public add-on discovery with loaded declarations, installed native
state and offline fallbacks. Add optional AddOn API 4 licensing metadata collected
before feature requirements. Use one inventory for cards, installation and updates.
Adopt SDK 0.1.6 normally through an immutable review dist and remove the local
AddOnUpdater subclass. The SDK registers EDD's existing updater; custom metadata,
notice and popup experiments are excluded. Retain one saved Pass, existing IDs and multisite source
policy. New companions require beta.40 and declare their own product identities.

Account Service 0.1.24 adds public updater/package identity for entirely new
products. Install Core first, then coordinated add-ons. Store publication and
client deployment remain separate; no live site was changed by this work.

See the workspace catalog-registration-sdk-20261127 report for native acceptance,
guard review, dependency provenance, exact packages and full file inventory.
