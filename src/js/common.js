const { defineAsyncComponent } = window['Vue'];
const { loadModule } = window["vue3-sfc-loader"]

const basePath = window.location.pathname.replace(/\/router\.php$/, '').replace(/\/index\.html$/, '').replace(/\/$/, '');

/* vue3-sfc-loader */
const options = {
    moduleCache: {
        vue: Vue,
    },
    getFile(url) {
        return fetch(url)
            .then(response => response.ok ? response.text() : Promise.reject(response));
    },
    addStyle(styleStr) {
        const style = document.createElement('style');
        style.textContent = styleStr;
        const ref = document.head.getElementsByTagName('style')[0] || null;
        document.head.insertBefore(style, ref);
    },
    log(type, ...args) {
        console.log(type, ...args);
    }
}

/**
 * 숫자의 자리수 맞춤
 */
Number.prototype.digit = function(digits) {
    return String(this).padStart(digits, '0');
}

/**
 * API와 통신
 * @param url
 * @param method
 * @param param
 * @returns {Promise}
 */
function api(url, method, param, no_dimmed) {
    if (url.startsWith('/')) {
        url = basePath + url;
    }
    let   body  = null;

    const adminKey = window.sessionStorage.getItem('adminKey');
    if (adminKey) {
        url += (url.indexOf('?') > -1) ? '&' : '?';
        url += 'adminKey=' + adminKey;
    }
    if (!method) method = 'GET';
    if (param) {
        if (method != 'POST') {
            param = {...param};
            for (let k in param) {
                if (param[k] == null || param[k] == '') delete param[k];
            }
            const p = (new URLSearchParams(param)).toString().replace('%2B', '%20');
            if (p) {
                url += (url.indexOf('?') > -1) ? '&' : '?';
                url += p;
            }
        }
        if (method == 'POST') {
            if (typeof param == 'object' && param.tagName && param.tagName == 'FORM') {
                body = new FormData(param);
            } else {
                body = new FormData();
                formAppendFromProxy(param, body)
            }
        }
    }
    if (new URL(location.href).searchParams.get('dashboard') == 'true') {
        url += (url.indexOf('?') > -1) ? '&' : '?';
        url += 'dashboard=true'
    }
    return new Promise(function(resolve, reject) {
        if (!no_dimmed) {
            window.app.request_s++;
        }
        if (window.app.request_s == 1) {
            window.app.setDimmed(true);
        }

        fetch(url, {
            method: method,
            body: body
        })
            .then((res) => res.json())
            .then((res) => {
                if (!no_dimmed) {
                    window.app.request_e++;
                }
                if (window.app.request_s == window.app.request_e) {
                    window.app.setDimmed(false);
                }
                if (param && res.status == 'success') {
                    document.querySelectorAll('input[type=file]').forEach((f) => {
                        f.value = ''
                        if (param[f.name]) {
                            if (typeof param[f.name] == 'object') {
                                param[f.name] = {};
                            } else {
                                param[f.name] = null;
                            }
                        }
                    });
                }

                if (res.status == 'error') {
                    if (res.code == '9999') { // 인증 오류
                        location.hash = '#/login';
                    } else {
                        if (res.message) {
                            window.app.alert({
                                header: 'API ERROR',
                                message: res.message
                            });
                        }
                    }
                }

                resolve(res);
            })
            .catch((error) => {
                window.app.request_e++;
                if (window.app.request_s == window.app.request_e) {
                    window.app.setDimmed(false);
                }

                window.app.alert({
                    header: 'API ERROR',
                    message: '통신오류 또는 비정상적인 응답입니다.'
                });
            });
    })
}

/**
 * multipart-upload
 * @param input
 * @returns object
 */
async function checkMultipleFiles(input) {
    const files = [];
    let upload_total_size = 0; // 업로드한 파일 용량

    for (let i = 0; i < input.files.length; i++) {
        const file = input.files[i];

        // 파일 정보를 읽는 비동기 작업을 Promise로 래핑
        const data = new Promise((resolve) => {
            const reader = new FileReader();
            reader.onload = (e) => {
                resolve({
                    name: file.name,
                    size: file.size,
                    type: file.type,
                    base64: e.target.result.split(',')[1],
                });
            };
            reader.readAsDataURL(file);
        });

        // Promise 배열에 추가
        files.push(data);

        upload_total_size += file.size;
    }

    const promisses = await Promise.all(files);
    upload_total_size = upload_total_size / 1024 / 1024;

    // 파일과 업로드 용량 반환
    return {
        files: promisses,
        size: upload_total_size,
    };
}

/**
 * proxy 데이터로 FormData를 구축
 * @param param vue 프록시 데이터
 * @param form  FormData 객체
 * @param suffix 이름 접두어
 */
function formAppendFromProxy(param, form, suffix)
{
    for (let k in param) {
        const name = (suffix) ? suffix+'['+k+']' : k
        if (typeof param[k] == 'object') {
            formAppendFromProxy(param[k], form, name)
        } else {
            form.append(name, param[k])
        }
    }
}