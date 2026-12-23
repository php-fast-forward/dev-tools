#!/usr/bin/env bash
set -euo pipefail

base_url="${INPUT_BASE_URL}"
title="${INPUT_TITLE}"
attempts="${INPUT_ATTEMPTS}"
delay="${INPUT_DELAY}"
expected_revision="${INPUT_EXPECTED_REVISION:-}"

if [[ ! "$attempts" =~ ^([1-9]|[12][0-9]|30)$ ]] || [[ ! "$delay" =~ ^([1-9]|[12][0-9]|30)$ ]]; then
    echo '::error::Deployment check attempts and delay must be integers between 1 and 30.'
    exit 1
fi

if [[ -n "$expected_revision" ]]; then
    if [[ ! "$expected_revision" =~ ^[a-f0-9]{40}:[0-9]+:[0-9]+$ ]]; then
        echo '::error::Expected publication revision must contain a commit SHA, run ID and attempt.'
        exit 1
    fi
    publication_deadline=$((SECONDS + 900))
    publication_state='not observed'
    while ((SECONDS < publication_deadline)); do
        remaining=$((publication_deadline - SECONDS))
        transfer_timeout=$((remaining < 10 ? remaining : 10))
        curl_status=0
        response="$(curl --silent --location --header 'Cache-Control: no-cache' --connect-timeout 5 --max-time "$transfer_timeout" --max-filesize 128 --write-out '\n%{http_code}' "${base_url}/deployment-revision.txt?revision=${expected_revision}" 2>/dev/null)" || curl_status=$?
        http_status="${response##*$'\n'}"
        if ((curl_status != 0)); then
            publication_state="transport failure (curl exit ${curl_status})"
        elif [[ "$http_status" == '200' ]]; then
            if [[ "${response%$'\n'*}" == "$expected_revision" ]]; then
                echo 'Expected report publication is reachable. Verifying report URLs.'
                break
            fi
            publication_state='a different publication is still served'
        elif [[ "$http_status" =~ ^[0-9]{3}$ ]]; then
            publication_state="publication marker returned HTTP ${http_status}"
        else
            publication_state='invalid publication response'
        fi
        echo "Waiting for report publication: ${publication_state}."
        remaining=$((publication_deadline - SECONDS))
        if ((remaining > 0)); then
            sleep "$((remaining < 10 ? remaining : 10))"
        fi
    done
    if ((SECONDS >= publication_deadline)); then
        echo "::error title=${title}::Expected report publication was not observed within 900 seconds: ${publication_state}. Inspect the report writer and Pages build before investigating report URLs."
        exit 1
    fi
fi

# Share one bounded budget across every URL, including transfers and waits.
deadline=$((SECONDS + 180))

check_url() {
    local url="$1" label="$2" attempt remaining transfer_timeout wait_time
    local http_status='000' curl_status=0

    for ((attempt = 1; attempt <= attempts; attempt++)); do
        remaining=$((deadline - SECONDS))
        if ((remaining <= 0)); then
            echo "::error title=${title}::${label} was not verified: deployment health checks exceeded the 180-second total budget."
            return 1
        fi
        transfer_timeout=$((remaining < 10 ? remaining : 10))
        echo "Checking ${label} (attempt ${attempt}/${attempts})"

        curl_status=0
        http_status="$(curl --silent --output /dev/null --location --connect-timeout 5 --max-time "$transfer_timeout" --write-out '%{http_code}' "$url" 2>/dev/null)" || curl_status=$?

        if ((SECONDS >= deadline)); then
            echo "::error title=${title}::${label} was not verified: deployment health checks exceeded the 180-second total budget."
            return 1
        fi
        if ((curl_status == 0)) && [[ "$http_status" =~ ^[23][0-9][0-9]$ ]]; then
            echo "${label} is reachable (${http_status})."
            return 0
        fi

        # Never print curl stderr or malformed response values (which may contain secrets).
        [[ "$http_status" =~ ^[0-9]{3}$ ]] || http_status='000'
        echo "Attempt ${attempt} failed (HTTP ${http_status}, curl exit ${curl_status})."
        if ((attempt < attempts)); then
            remaining=$((deadline - SECONDS))
            wait_time=$((remaining < delay ? remaining : delay))
            if ((wait_time > 0)); then
                sleep "$wait_time"
            fi
        fi
    done

    echo "::error title=${title}::${label} is not reachable. Last HTTP status: ${http_status}; curl exit: ${curl_status}."
    return 1
}

while IFS='|' read -r relative_path label; do
    if [ -z "${label}" ]; then
        continue
    fi

    check_url "${base_url}${relative_path}" "${label}"
done <<EOF_CHECKS
${INPUT_CHECKS}
EOF_CHECKS
