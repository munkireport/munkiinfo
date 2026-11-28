#!/usr/local/munkireport/munkireport-python3
"""
munkiinfo for munkireport
"""

import json
import os
import plistlib
import re
import sys
import tempfile
import urllib.parse

# pylint: disable=E0611
from Foundation import CFPreferencesCopyAppValue
# pylint: enable=E0611

# For Swift MunkiTools compatibility, use CFPreferencesCopyAppValue directly
class Prefs:
    """Simple prefs wrapper for CFPreferencesCopyAppValue"""
    @staticmethod
    def pref(pref_name):
        """Read a preference value"""
        return CFPreferencesCopyAppValue(pref_name, 'ManagedInstalls')

prefs = Prefs()

# URL preference keys that may embed credentials or tokens
URL_PREFS = (
    'SoftwareRepoURL',
    'PackageURL',
    'CatalogURL',
    'ManifestURL',
    'ClientResourceURL',
    'IconURL',
    'HelpURL',
    'SoftwareUpdateServerURL',
)


def objc_to_python(value):
    """Convert bridged Foundation collection types to plain Python objects."""
    if value is None or isinstance(value, (bool, int, float, str)):
        return value
    # Prefer mapping detection before sequences (dict([]) would wrongly become {})
    if hasattr(value, 'keys') and hasattr(value, '__getitem__') and not isinstance(value, (str, bytes)):
        try:
            return {objc_to_python(k): objc_to_python(v) for k, v in dict(value).items()}
        except Exception:
            pass
    # NSArray / sequence (exclude strings/bytes)
    try:
        if hasattr(value, '__iter__') and not isinstance(value, (str, bytes)):
            return [objc_to_python(v) for v in list(value)]
    except Exception:
        pass
    return value

def pref_to_str(pref_value):
    """If the value of a preference is None return an empty string type
    so we can write this data to a plist. Convert Bool values to strings
    for easy display in MunkiReport. Serialize arrays/dicts as JSON."""
    if pref_value is None:
        # convert to empty string for values that are not set
        return ''
    if pref_value is True:
        return 'True'
    if pref_value is False:
        return 'False'
    if isinstance(pref_value, (str, int, float)):
        return pref_value
    python_value = objc_to_python(pref_value)
    if isinstance(python_value, (str, int, float)):
        return python_value
    try:
        return json.dumps(python_value, sort_keys=True, separators=(',', ':'), default=str)
    except (TypeError, ValueError):
        return str(python_value)

def sanitize_url(url):
    """Strip userinfo and query/fragment from URLs that may contain secrets.

    Fails closed (empty string) when the value looks credential-bearing but
    cannot be parsed safely.
    """
    if url is None:
        return ''
    if not isinstance(url, str):
        url = str(url)
    if not url:
        return ''
    try:
        # Scheme-relative: //user:pass@host/path
        if url.startswith('//'):
            url = 'https:' + url
        parsed = urllib.parse.urlparse(url)
        if not parsed.scheme or not parsed.hostname:
            if '@' in url or '?' in url or '#' in url:
                return ''
            return url
        host = parsed.hostname
        # urlparse strips brackets from IPv6; put them back
        if ':' in host and not host.startswith('['):
            host = '[%s]' % host
        try:
            port = parsed.port
        except ValueError:
            return ''
        netloc = host
        if port:
            netloc = '%s:%s' % (host, port)
        return urllib.parse.urlunparse((
            parsed.scheme,
            netloc,
            parsed.path or '',
            '',
            '',
            '',
        ))
    except Exception:
        return ''

def munki_prefs():
    """A full listing of all Munki preferences"""
    ''' https://github.com/munki/munki/wiki/Preferences '''
    ''' Last updated for Munki 7.4 '''
    our_prefs = [
        'AggressiveUpdateNotificationDays',
        'AllowLowDataOverride',
        'AppleSoftwareUpdatesIncludeMajorOSUpdates',
        'AppleSoftwareUpdatesOnly',
        'CatalogURL',
        'ClientCertificateAcceptableCAs',
        'ClientCertificatePath',
        'ClientIdentifier',
        'ClientKeyPath',
        'ClientResourcesFilename',
        'ClientResourceURL',
        'CustomSidebarItems',
        'DaysBetweenNotifications',
        'DownloadRetries',
        'DownloadRetrySleepSeconds',
        'EmulateProfileSupport',
        'FollowHTTPRedirects',
        'HelpURL',
        'IconURL',
        'IgnoreMiddleware',
        'IgnoreSystemProxies',
        'InstallAppleSoftwareUpdates',
        'InstallRequiresLogout',
        'LocalOnlyManifest',
        'LogFile',
        'LoggingLevel',
        'LogToSyslog',
        'ManagedInstallDir',
        'ManifestURL',
        'MaxSizeOverLowDataConnection',
        'MSCAllowNotificationWindow',
        'MSCAllowedNotificationWindowEnd',
        'MSCAllowedNotificationWindowStart',
        'MSCOfferToForceQuitBlockingApps',
        'MSCOfferToQuitBlockingApps',
        'MSCOfferToUpdateOthers',
        'MSUDebugLogEnabled',
        'MSULogEnabled',
        # OldestUpdateDays / PendingUpdateCount are runtime bookkeeping and
        # change often; omit to avoid re-upload every check-in.
        'PackageURL',
        'PackageVerificationMode',
        'PerformAuthRestarts',
        'RecoveryKeyFile',
        'ShowOptionalInstallsForHigherOSVersions',
        'ShowRemovalDetail',
        'SoftwareRepoCACertificate',
        'SoftwareRepoCAPath',
        'SoftwareRepoURL',
        'SoftwareUpdateServerURL',
        'SuppressAutoInstall',
        'SuppressLoginwindowInstall',
        'SuppressStopButtonOnInstall',
        'SuppressUserNotification',
        'UnattendedAppleUpdates',
        'UseClientCertificate',
        'UseClientCertificateCNAsClientIdentifier',
        'UseNotificationCenterDays',
        # 'AdditionalHttpHeaders',  # often contains auth secrets; left out intentionally
    ]
    return our_prefs

def formatted_prefs():
    """Formatted dictionary object for output to plist"""
    my_dict = {}
    for pref in munki_prefs():
        pref_value = pref_to_str(prefs.pref(pref))
        if pref in URL_PREFS:
            pref_value = sanitize_url(pref_value)
        my_dict[pref] = pref_value
    return my_dict

def get_munkiprotocol():
    """The protocol munki is using"""
    software_repo_url = pref_to_str(prefs.pref('SoftwareRepoURL'))
    try:
        url_parse = urllib.parse.urlparse(software_repo_url)
        return url_parse.scheme
    except AttributeError:
        return 'Could not obtain protocol'

def middleware_checks():
    """Check for middleware, get version if supported"""
    # Munki 7 uses /usr/local/munki/middleware/ directory with .plugin files (Mach-O binaries)
    # Pre-Munki 7 uses .py files in /usr/local/munki/
    middleware_dir = '/usr/local/munki/middleware'
    middleware_version = None
    middleware_name = None
    
    # Check if Munki 7 middleware directory exists
    if os.path.isdir(middleware_dir):
        # Munki 7: Check middleware directory for .plugin files (compiled middleware)
        try:
            for filename in os.listdir(middleware_dir):
                if filename.endswith('.plugin'):
                    # Munki 7 uses compiled .plugin files (Mach-O binaries)
                    # Version information is not easily extractable from binaries
                    middleware_name = os.path.splitext(filename)[0]
                    # For .plugin files, we can't easily extract version without running the binary
                    # Just use the name without version
                    # Only process first middleware file found
                    break
        except (OSError, IOError):
            pass
    else:
        # Pre-Munki 7: Check for .py middleware files in /usr/local/munki/
        try:
            for filename in os.listdir('/usr/local/munki'):
                if filename.startswith('middleware') and os.path.splitext(filename)[1] == '.py':
                    # Get the middleware version without running it, cuz that makes problems
                    middleware_path = os.path.join('/usr/local/munki', filename)
                    try:
                        with open(middleware_path, "r", encoding='utf-8', errors='replace') as f:
                            for line in f:
                                if "__version__ = " in line:
                                    middleware_version = re.sub("__version__ = ",'', re.sub("'",'', line.strip()))
                                    break
                    except (IOError, OSError, ValueError):
                        pass
                    middleware_name = os.path.splitext(filename)[0]
                    # Only process first middleware file found
                    break
        except (OSError, IOError):
            pass

    if middleware_name and middleware_version:
        return middleware_name + '-' + middleware_version
    elif middleware_name:
        return middleware_name
    else:
        return ""

def munkiinfo_report():
    """Build our report data for our munkiinfo plist"""
    munkiprotocol = get_munkiprotocol()
    if 'file' in munkiprotocol:
        munkiprotocol = 'localrepo'

    AppleCatalogURL = str(CFPreferencesCopyAppValue('CatalogURL', 'com.apple.SoftwareUpdate'))
    if AppleCatalogURL == 'None':
        AppleCatalogURL = ''
    AppleCatalogURL = sanitize_url(AppleCatalogURL)

    middleware_info = middleware_checks()

    report = {
        'AppleCatalogURL': AppleCatalogURL,
        'munkiprotocol': munkiprotocol,
        'Middleware': middleware_info
    }

    report.update(formatted_prefs())
    return [report]

def main():
    """Main"""

    result = munkiinfo_report()

    # Write munkiinfo report to cache
    cachedir = '%s/cache' % os.path.dirname(os.path.realpath(__file__))
    # Create cache directory if it doesn't exist
    if not os.path.exists(cachedir):
        os.makedirs(cachedir)
    output_plist = os.path.join(cachedir, 'munkiinfo.plist')

    # Atomic write so a failed dump cannot leave a truncated plist
    fd, tmp_path = tempfile.mkstemp(prefix='munkiinfo.', suffix='.plist', dir=cachedir)
    try:
        with os.fdopen(fd, 'wb') as fp:
            plistlib.dump(result, fp, fmt=plistlib.FMT_XML)
        os.replace(tmp_path, output_plist)
    except Exception as err:
        try:
            if os.path.exists(tmp_path):
                os.unlink(tmp_path)
        except OSError:
            pass
        sys.stderr.write('munkiinfo.py: failed to write plist: %s\n' % err)

if __name__ == "__main__":
    main()
