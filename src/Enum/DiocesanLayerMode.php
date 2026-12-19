<?php

namespace LiturgicalCalendar\Api\Enum;

/**
 * How the celebrations of a diocese are applied to the calendar of its nation.
 *
 * - `SETTLED`: the diocese is requested on its own (`/calendar/diocese/{id}`). Its rows are created like the rows of a
 *   nation, and every day they touch is settled by the Table of Liturgical Days: a diocesan feast or solemnity displaces
 *   the memorials and the weekday of its day, a feast on a Sunday of Ordinary Time is omitted, a solemnity replaces it.
 * - `BESIDE`: the diocese is one member of a group of dioceses. Its celebrations are shown beside those of the nation,
 *   labelled, and displace nothing: feasts and memorials are skipped on Sundays and Solemnities with a message, and
 *   solemnities are added with a note when they meet a Sunday or another Solemnity.
 */
enum DiocesanLayerMode: string
{
    case SETTLED = 'settled';
    case BESIDE  = 'beside';
}
