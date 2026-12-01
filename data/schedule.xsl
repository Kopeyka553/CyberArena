<?xml version="1.0" encoding="UTF-8"?>
<xsl:stylesheet version="1.0" xmlns:xsl="http://www.w3.org/1999/XSL/Transform">
    <xsl:output method="html" encoding="UTF-8" omit-xml-declaration="yes"/>

    <xsl:param name="discipline" select="''"/>
    <xsl:param name="day" select="''"/>
    <xsl:param name="format" select="''"/>

    <xsl:template match="/schedule">
        <xsl:variable name="filtered" select="tournament[
            ($discipline = '' or discipline = $discipline) and
            ($day = '' or day = $day) and
            ($format = '' or format = $format)
        ]"/>

        <xsl:choose>
            <xsl:when test="count($filtered) = 0">
                <div class="booking-item-card text-center py-4 text-secondary">
                    По выбранным фильтрам турниров не найдено.
                </div>
            </xsl:when>
            <xsl:otherwise>
                <div class="table-responsive cyber-card p-2">
                    <table class="table table-dark table-hover align-middle mb-0 schedule-table">
                        <thead>
                            <tr>
                                <th>Дата и время</th>
                                <th>Дисциплина</th>
                                <th>Название турнира</th>
                                <th>Формат</th>
                                <th>Взнос / Призовой</th>
                                <th>Статус</th>
                                <th class="text-end">Действие</th>
                            </tr>
                        </thead>
                        <tbody>
                            <xsl:for-each select="$filtered">
                                <tr>
                                    <td>
                                        <div class="fw-bold"><xsl:value-of select="date"/> | <xsl:value-of select="time"/></div>
                                        <div class="booking-sublabel"><xsl:value-of select="day"/></div>
                                    </td>
                                    <td>
                                        <span class="discipline-badge"><xsl:value-of select="discipline"/></span>
                                    </td>
                                    <td class="fw-bold"><xsl:value-of select="title"/></td>
                                    <td><xsl:value-of select="format"/></td>
                                    <td>
                                        <xsl:value-of select="entry_fee"/> / <strong class="text-white"><xsl:value-of select="prize"/></strong>
                                    </td>
                                    <td>
                                        <xsl:choose>
                                            <xsl:when test="status = 'Открыта'">
                                                <span style="color: #4ade80;" class="fw-semibold"><xsl:value-of select="status"/></span>
                                            </xsl:when>
                                            <xsl:otherwise>
                                                <span class="text-secondary fw-semibold"><xsl:value-of select="status"/></span>
                                            </xsl:otherwise>
                                        </xsl:choose>
                                    </td>
                                    <td class="text-end">
                                        <xsl:choose>
                                            <xsl:when test="status = 'Открыта'">
                                                <button type="button"
                                                        class="btn btn-cyber-outline btn-sm px-3 js-register-tournament"
                                                        data-id="{@id}"
                                                        data-title="{title}"
                                                        data-discipline="{discipline}"
                                                        data-date="{date} {time}">
                                                    Участвовать
                                                </button>
                                            </xsl:when>
                                            <xsl:otherwise>
                                                <button type="button" class="btn btn-cyber-outline btn-sm px-3" disabled="disabled">
                                                    Скоро
                                                </button>
                                            </xsl:otherwise>
                                        </xsl:choose>
                                    </td>
                                </tr>
                            </xsl:for-each>
                        </tbody>
                    </table>
                </div>
            </xsl:otherwise>
        </xsl:choose>
    </xsl:template>
</xsl:stylesheet>