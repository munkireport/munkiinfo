Munki Info module
================

An extension to the munkireport module as such that module is a requirement. Contains additional munki preferences and widgets.

The following information is stored in the munkiinfo table:

_NOTE:_ the names line up with [Munki Preferences](https://github.com/munki/munki/wiki/Preferences) as such no description is given

Munki Preference Keys
------

Supported [Munki Preferences](https://github.com/munki/munki/wiki/Preferences) (through Munki 7.4):

* AggressiveUpdateNotificationDays
* AllowLowDataOverride
* AppleSoftwareUpdatesIncludeMajorOSUpdates
* AppleSoftwareUpdatesOnly
* CatalogURL
* ClientCertificateAcceptableCAs
* ClientCertificatePath
* ClientIdentifier
* ClientKeyPath
* ClientResourceURL
* ClientResourcesFilename
* CustomSidebarItems
* DaysBetweenNotifications
* DownloadRetries
* DownloadRetrySleepSeconds
* EmulateProfileSupport
* FollowHTTPRedirects
* HelpURL
* IconURL
* IgnoreMiddleware
* IgnoreSystemProxies
* InstallAppleSoftwareUpdates
* InstallRequiresLogout
* LocalOnlyManifest
* LogFile
* LogToSyslog
* LoggingLevel
* MSCAllowNotificationWindow
* MSCAllowedNotificationWindowEnd
* MSCAllowedNotificationWindowStart
* MSCOfferToForceQuitBlockingApps
* MSCOfferToQuitBlockingApps
* MSCOfferToUpdateOthers
* MSUDebugLogEnabled
* MSULogEnabled
* ManagedInstallDir
* ManifestURL
* MaxSizeOverLowDataConnection
* PackageURL
* PackageVerificationMode
* PerformAuthRestarts
* RecoveryKeyFile
* ShowOptionalInstallsForHigherOSVersions
* ShowRemovalDetail
* SoftwareRepoCACertificate
* SoftwareRepoCAPath
* SoftwareRepoURL
* SoftwareUpdateServerURL
* SuppressAutoInstall
* SuppressLoginwindowInstall
* SuppressStopButtonOnInstall
* SuppressUserNotification
* UnattendedAppleUpdates
* UseClientCertificate
* UseClientCertificateCNAsClientIdentifier
* UseNotificationCenterDays

`AdditionalHttpHeaders` is intentionally not collected (may contain auth secrets).
`OldestUpdateDays` and `PendingUpdateCount` are omitted (runtime bookkeeping that would force re-upload every check-in).
URL preferences are stored with userinfo and query/fragment stripped (client and server). Existing rows are cleaned by migration `2026_10_29_000002`.

These are the only non-ManagedInstall preference values stored in this module

* AppleCatalogURL - This is the catalog that `/usr/sbin/softwareupdate` will use to find updates
* munkiprotocol - This is the url scheme for the `SoftwareRepoURL` key. This is used for widgets. 
* Middleware - Displayed when middleware is installed (name, and version when available)


Table Schema
------

munkiinfo_key - VARCHAR(255) - Munki preference key name
munkiinfo_value - TEXT - Munki preference key value