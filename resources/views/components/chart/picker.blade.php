{{--
    Holds which point or column of the <x-chart.plot> inside it is pointed at or tapped, as
    `active`: its number from 1, or null. What shows the value goes inside it too, with
    `x-show="active === 3"`.
--}}
<div
    x-data="{
        active: null,
        pick(event) {
            const plot = event.currentTarget;
            const box = plot.getBoundingClientRect();
            const count = Number(plot.dataset.count);
            const position = (event.clientX - box.left) / box.width * count;
            const number = plot.hasAttribute('data-columns') ? Math.floor(position) + 1 : Math.round(position);
            this.active = Math.min(count, Math.max(1, number));
        },
    }"
    x-on:click.outside="active = null"
    {{ $attributes }}
>
    {{ $slot }}
</div>
