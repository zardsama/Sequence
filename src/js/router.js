export const { loadModule } = window["vue3-sfc-loader"]

async function getRoutes() {
    const routes = [];
    return new Promise(async (resolve) => {
        fetch(basePath + '/json/routes.json')
            .then(response => response.json())
            .then(json => {
                json.forEach(item => {
                    let path = item.path;
                    let template = path.replace(/:.*$/, '');
                    if (template == '/') template = 'main';
                    item.component = () => loadModule(basePath + '/components/' + template + '.vue', options);

                    routes.push(item);
                });
                resolve(routes);
            });
    });
}

export const router = VueRouter.createRouter({
    history: VueRouter.createWebHashHistory(),
    routes: await getRoutes()
});

router.beforeEach(async (to, from, next) => {
    if (!to.matched[0]) {
        window.alert('등록되지 않은 route');
        next(false);
    } else {
        next();
    }
});