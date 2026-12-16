@import("exolnet/laravel-envoy")

@task('deploy:publish')
    echo "Publishing {{ $releasePath }}"
@endtask

@task('project:hello')
    echo "Hello {{ $environment->getName() }}"
@endtask
