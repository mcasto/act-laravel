@php($day = $day ?? 'tomorrow')
<div>
    <p>Hello {{ $name }},</p>

    <p>
        This is a reminder that you have a reservation for our performance of {{ $show_name }} {{ $day }}
        at {{ $performance_time }}. ACT does not allow pets at our performances.
    </p>

    <p>
        The Lobby opens for our Social Hour 1 hour prior to the start of the show. We feature wine, beer, Coke,
        bottled water as well as Swiss Miss hot chocolate and fresh brewed coffee. We also have a variety of snacks
        (both sweet or salty) available.
    </p>

    <p>
        We are located at <a href="https://maps.app.goo.gl/GDcWXmn2CCJZFLXK8">Antonio Vega Muñoz 14-46, Cuenca</a>, between Coronel Talbot and Estevez Toral.
    </p>

    <p>
        Thank you for making reservations for our show, we look forward to seeing you {{ $day }}!
    </p>
</div>
