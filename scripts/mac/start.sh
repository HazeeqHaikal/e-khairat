#!/bin/bash
echo "Starting FYP project (Apache)..."
sudo apachectl start 2>/dev/null || sudo apachectl restart
echo "Done. Visit: http://khairat.local:8080/"
