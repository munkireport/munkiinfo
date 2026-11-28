<?php
/**
 * munkiinfo status module class
 *
 * @package munkireport
 * @author
 **/
class munkiinfo_controller extends Module_controller
{
    protected $module_path;
    protected $view_path;

    /** Allowed keys for scroll widgets (must match provides.yml widgets). */
    private $scroll_widget_keys = [
        'PackageURL',
        'SoftwareRepoURL',
        'LogFile',
        'ClientIdentifier',
        'ManagedInstallDir',
    ];

    /*** Protect methods with auth! ****/
    public function __construct()
    {
        // Store module path
        $this->module_path = dirname(__FILE__);
        $this->view_path = dirname(__FILE__) . '/views/';
    }

    /**
     * Default method
     *
     * @author
     **/
    public function index()
    {
        echo "You've loaded the munkiinfo module!";
    }

    /**
     * undocumented function summary
     *
     * Undocumented function long description
     *
     * @param type var Description
     * @return {11:return type}
     */
    public function listing($value = '')
    {
        if (! $this->authorized()) {
            redirect('auth/login');
        }
        $data['page'] = 'clients';
        $data['scripts'] = array("clients/client_list.js");
        $obj = new View();
        $obj->view('munkiprotocol_listing', $data, $this->view_path);
    }

    /**
     * Get Munki Protocol Statistics
     *
     * @author erikng
     **/
    public function get_protocol_stats()
    {
        if (! $this->authorized()) {
            jsonView(['error' => 'Not authorized'], 403);
            return;
        }

        $sql = "SELECT  COUNT(1) as total,
                        COUNT(CASE WHEN `munkiinfo_value` = 'http' THEN 1 END) AS http,
                        COUNT(CASE WHEN `munkiinfo_value` = 'https' THEN 1 END) AS https,
                        COUNT(CASE WHEN `munkiinfo_value` = 'localrepo' THEN 1 END) AS localrepo
                        FROM munkiinfo
                        LEFT JOIN reportdata USING (serial_number)
                        ".get_machine_group_filter()."
                        AND `munkiinfo_key` = 'munkiprotocol'";

        $queryobj = new Munkiinfo_model;
        jsonView($queryobj->query($sql)[0]);
    }

    /**
     * Get data for scroll widget
     *
     * @return void
     * @author tuxudo
     **/
    public function get_scroll_widget($column)
    {
        if (! $this->authorized()) {
            jsonView(['error' => 'Not authorized'], 403);
            return;
        }

        // Remove non-column name characters, then allowlist
        $column = preg_replace("/[^A-Za-z0-9_]/", '', $column);
        if (! in_array($column, $this->scroll_widget_keys, true)) {
            jsonView(['error' => "Column '$column' not allowed"], 400);
            return;
        }

        // Alias is allowlisted; key value is bound
        $sql = "SELECT  `munkiinfo_value` as ".$column.",
                        COUNT(`munkiinfo_value`) AS count
                        FROM munkiinfo
                        LEFT JOIN reportdata USING (serial_number)
                        ".get_machine_group_filter()."
                        AND `munkiinfo_key` = ? AND `munkiinfo_value` <> '' AND `munkiinfo_value` IS NOT NULL
                        GROUP BY `munkiinfo_value`
                        ORDER BY count DESC";

        $queryobj = new Munkiinfo_model;
        jsonView($queryobj->query($sql, [$column]));
    }

    /**
     * Get munki preferences for serial_number
     *
     * @param string $serial serial number
     * @author clburlison
     **/
    public function get_data($serial = '')
    {
        if (! $this->authorized()) {
            jsonView(['error' => 'Not authorized'], 403);
            return;
        }

        $serial = preg_replace("/[^A-Za-z0-9_\-]/", '', $serial);
        $out = array();
        $munkiinfo = new munkiinfo_model;
        foreach ($munkiinfo->retrieve_records($serial) as $prefs) {
            $out[$prefs->rs['munkiinfo_key']] = $prefs->rs['munkiinfo_value'];
        }

        jsonView($out);
    }
} // END class munkiinfo_module
